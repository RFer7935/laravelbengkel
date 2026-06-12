@include('partials.head', ['title' => 'Catat Pengeluaran - Bengkel Pro', 'allowedRoles' => ['admin', 'kasir']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-cashier', ['active' => 'pengeluaran'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-cashier')

        <!-- Content Body -->
        <div class="p-8 space-y-8">
            <!-- Toast message -->
            <div id="toast" class="hidden fixed bottom-5 right-5 z-50 flex items-center gap-3 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-xl transition-all duration-300">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                <span id="toast-message" class="text-sm font-semibold">Pengeluaran berhasil disimpan!</span>
            </div>

            <!-- Page Title -->
            <div class="flex justify-between items-center">
                <div>
                    <h2 class="text-2xl font-extrabold text-slate-800 tracking-tight">Catat Pengeluaran Operasional</h2>
                    <p class="text-slate-500 text-sm mt-1">Catat biaya operasional harian (utilitas, konsumsi, kebersihan, dll).</p>
                </div>
                <div class="bg-white border border-slate-100 rounded-2xl px-5 py-3 text-center shadow-sm">
                    <span class="text-[10px] text-slate-400 font-bold block uppercase tracking-wider">Pengeluaran Hari Ini</span>
                    <span id="total-expense" class="text-lg font-extrabold text-rose-600 mt-0.5 block">Rp 375.000</span>
                </div>
            </div>

            <!-- Layout Grid -->
            <div class="grid grid-cols-1 xl:grid-cols-3 gap-8 items-start">
                
                <!-- Left: Form to record expense (Col Span 2) -->
                <div class="xl:col-span-2">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                        <h3 class="text-lg font-bold text-slate-800 mb-6">Form Pengeluaran Baru</h3>
                        
                        <form id="expense-form" onsubmit="saveExpense(event)" class="space-y-6">
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6">
                                <!-- Deskripsi -->
                                <div class="sm:col-span-2">
                                    <label for="desc" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Deskripsi Pengeluaran</label>
                                    <input type="text" id="desc" placeholder="Misal: Tagihan Wifi Mei, Sapu & Alat Pel" required
                                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                </div>

                                <!-- Kategori -->
                                <div>
                                    <label for="category" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Kategori</label>
                                    <select id="category" required
                                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                        <option value="" disabled selected>Pilih Kategori...</option>
                                        <option value="Utilitas">Utilitas (Listrik/Air/Internet)</option>
                                        <option value="Kebersihan">Alat & Bahan Kebersihan</option>
                                        <option value="Alat Tulis">Alat Tulis Kantor (ATK)</option>
                                        <option value="Konsumsi">Konsumsi Staf & Montir</option>
                                        <option value="Suku Cadang Urgent">Suku Cadang Urgent (Beli Eceran)</option>
                                        <option value="Lainnya">Lain-lain</option>
                                    </select>
                                </div>

                                <!-- Jumlah Rp -->
                                <div>
                                    <label for="amount" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Jumlah Nominal (Rp)</label>
                                    <div class="relative flex items-center">
                                        <span class="absolute left-4 text-slate-400 text-sm font-bold">Rp</span>
                                        <input type="number" id="amount" placeholder="Contoh: 150000" min="1000" required
                                            class="w-full pl-11 pr-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-800 placeholder-slate-400 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                    </div>
                                </div>

                                <!-- Alokasi Beban Entitas -->
                                <div>
                                    <label for="allocation" class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Alokasi Beban Pembayar</label>
                                    <select id="allocation" required
                                        class="w-full px-4 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-700 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                                        <option value="" disabled selected>Pilih Alokasi...</option>
                                        <option value="Andi">Entitas Andi</option>
                                        <option value="Budi">Entitas Budi</option>
                                        <option value="Ceci">Entitas Ceci</option>
                                        <option value="Dibagi Rata">Dibagi Rata (3 Entitas)</option>
                                    </select>
                                </div>

                                <!-- Unggah Struk Belanja -->
                                <div>
                                    <label class="block text-xs font-semibold text-slate-500 uppercase tracking-wider mb-2">Unggah Struk / Bukti Kwitansi</label>
                                    <div class="relative flex items-center">
                                        <input type="file" id="receipt-file" accept="image/*" onchange="previewReceipt(event)" class="hidden">
                                        <label for="receipt-file" class="w-full px-4 py-2.5 bg-slate-50 border border-dashed border-slate-300 rounded-xl text-slate-500 text-sm flex items-center justify-center gap-2 cursor-pointer hover:border-emerald-500 hover:text-emerald-700 hover:bg-emerald-50/20 transition-all">
                                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-slate-400 group-hover:text-emerald-600">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 0 1 5.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 0 0 2.25 2.25h15A2.25 2.25 0 0 0 21.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 0 0-1.134-.175 2.31 2.31 0 0 1-1.64-1.055l-.822-1.316a2.192 2.192 0 0 0-1.736-1.039 48.774 48.774 0 0 0-5.232 0 2.192 2.192 0 0 0-1.736 1.039l-.821 1.316Z" />
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 1 1-9 0 4.5 4.5 0 0 1 9 0ZM18.75 10.5h.008v.008h-.008V10.5Z" />
                                            </svg>
                                            <span id="upload-label" class="font-medium">Pilih Foto Struk...</span>
                                        </label>
                                    </div>
                                </div>
                            </div>

                            <!-- Form Actions -->
                            <div class="pt-6 border-t border-slate-100 flex justify-end gap-3">
                                <button type="reset" onclick="resetForm()" class="px-5 py-2.5 border border-slate-200 hover:border-slate-300 text-slate-600 rounded-xl text-sm font-semibold transition-all cursor-pointer">
                                    Reset Form
                                </button>
                                <button type="submit" class="bg-[#006341] hover:bg-[#005034] text-white font-bold py-2.5 px-6 rounded-xl flex items-center gap-2 shadow-md hover:shadow-lg transition-all cursor-pointer text-sm">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                                    </svg>
                                    <span>Simpan Pengeluaran</span>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Right: Receipt Image Preview Card -->
                <div class="space-y-6">
                    <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm flex flex-col items-center text-center">
                        <h3 class="text-sm font-bold text-slate-800 self-start mb-4">Preview Stuk Terunggah</h3>
                        
                        <!-- Box Preview container -->
                        <div id="receipt-preview-container" class="w-full aspect-[3/4] bg-slate-50 border border-slate-200 rounded-2xl flex flex-col items-center justify-center p-4 text-slate-400 overflow-hidden relative">
                            <!-- Empty State -->
                            <div id="preview-empty" class="space-y-2">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="w-12 h-12 mx-auto text-slate-300">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                                </svg>
                                <span class="text-xs font-semibold block text-slate-400">Struk belum terpilih</span>
                                <span class="text-[10px] text-slate-400">Pilih file untuk melihat struk mockup digital di sini.</span>
                            </div>

                            <!-- Styled Simulated Mockup Receipt (Hidden by default, shown after file selected) -->
                            <div id="preview-mockup" class="hidden w-full h-full bg-white text-left p-6 font-mono text-xs text-slate-700 flex flex-col justify-between shadow-inner rounded-xl border border-slate-200/50">
                                <div>
                                    <div class="text-center font-bold text-sm tracking-tight text-slate-800">SPBU COCO 31.1234</div>
                                    <div class="text-center text-[10px] text-slate-400 mt-0.5">JL. RAYA SERPONG KM 8, TANGERANG</div>
                                    <div class="border-b border-dashed border-slate-300 my-3"></div>
                                    
                                    <div class="flex justify-between text-[10px] text-slate-500">
                                        <span>TANGGAL: 25/05/2026</span>
                                        <span>WAKTU: 14:10</span>
                                    </div>
                                    <div class="flex justify-between text-[10px] text-slate-500 mt-0.5">
                                        <span>NO. TRANSAKSI: TX-88273</span>
                                        <span>PETUGAS: BUDI</span>
                                    </div>
                                    <div class="border-b border-dashed border-slate-300 my-3"></div>

                                    <div class="space-y-1.5">
                                        <div class="flex justify-between font-bold text-slate-800">
                                            <span id="preview-item-name">BENSIN PERTAMAX</span>
                                            <span id="preview-item-price">Rp 150.000</span>
                                        </div>
                                        <div class="text-[10px] text-slate-400">11.62 LTR x Rp 12.900</div>
                                    </div>
                                </div>

                                <div>
                                    <div class="border-b border-dashed border-slate-300 my-3"></div>
                                    <div class="flex justify-between font-extrabold text-sm text-slate-800">
                                        <span>TOTAL</span>
                                        <span id="preview-total-price">Rp 150.000</span>
                                    </div>
                                    <div class="flex justify-between text-[10px] text-slate-400 mt-1">
                                        <span>BAYAR (CASH)</span>
                                        <span id="preview-total-paid">Rp 150.000</span>
                                    </div>
                                    <div class="border-b border-dashed border-slate-300 my-3"></div>
                                    <div class="text-center text-[9px] text-slate-400">TERIMA KASIH ATAS KUNJUNGAN ANDA</div>
                                </div>
                            </div>

                        </div>
                    </div>
                </div>

            </div>

            <!-- Ledger Table Section -->
            <section class="bg-white border border-slate-100 rounded-3xl p-6 shadow-sm">
                <div class="flex justify-between items-center mb-6">
                    <div>
                        <h3 class="text-lg font-bold text-slate-800">Riwayat Pengeluaran Hari Ini</h3>
                        <p class="text-slate-400 text-xs mt-0.5">Daftar pencatatan pengeluaran harian dan status persetujuan.</p>
                    </div>
                </div>

                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-sm text-slate-600">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-6 py-3">Nama Pengeluaran</th>
                                <th class="px-6 py-3">Kategori</th>
                                <th class="px-6 py-3">Pembayar / Alokasi</th>
                                <th class="px-6 py-3 text-right">Nominal</th>
                                <th class="px-6 py-3 text-center">Struk</th>
                                <th class="px-6 py-3 text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody id="expense-table-body" class="divide-y divide-slate-50 font-medium">
                            <!-- Row 1 -->
                            <tr class="hover:bg-slate-50/30 transition-colors">
                                <td class="px-6 py-4 text-slate-800 font-semibold">Bensin Pertamax (Motor Operasional)</td>
                                <td class="px-6 py-4 text-slate-500 font-normal">Utilitas</td>
                                <td class="px-6 py-4 text-slate-600 font-medium">Entitas Budi</td>
                                <td class="px-6 py-4 text-right text-slate-850 font-bold">Rp 150.000</td>
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex items-center gap-1 text-[10px] text-emerald-600 font-bold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-100 select-none cursor-pointer">
                                        Ada Struk
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                        Disetujui
                                    </span>
                                </td>
                            </tr>
                            <!-- Row 2 -->
                            <tr class="hover:bg-slate-50/30 transition-colors">
                                <td class="px-6 py-4 text-slate-800 font-semibold">Sapu, Alat Pel & Cairan Karbol</td>
                                <td class="px-6 py-4 text-slate-500 font-normal">Kebersihan</td>
                                <td class="px-6 py-4 text-slate-600 font-medium">Dibagi Rata</td>
                                <td class="px-6 py-4 text-right text-slate-850 font-bold">Rp 75.000</td>
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex items-center gap-1 text-[10px] text-emerald-600 font-bold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-100 select-none cursor-pointer">
                                        Ada Struk
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                        Disetujui
                                    </span>
                                </td>
                            </tr>
                            <!-- Row 3 -->
                            <tr class="hover:bg-slate-50/30 transition-colors">
                                <td class="px-6 py-4 text-slate-800 font-semibold">Makan Siang & Es Teh (Rapat Mingguan)</td>
                                <td class="px-6 py-4 text-slate-500 font-normal">Konsumsi</td>
                                <td class="px-6 py-4 text-slate-600 font-medium">Dibagi Rata</td>
                                <td class="px-6 py-4 text-right text-slate-850 font-bold">Rp 150.000</td>
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex items-center gap-1 text-[10px] text-emerald-600 font-bold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-100 select-none cursor-pointer">
                                        Ada Struk
                                    </span>
                                </td>
                                <td class="px-6 py-4 text-center">
                                    <span class="inline-flex items-center px-3 py-1 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-100/50 text-[10px] font-extrabold uppercase tracking-wide">
                                        Disetujui
                                    </span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </section>

        </div>
    </main>

    <!-- JS Form Logic -->
    <script>
        let opexList = [];
        let isReceiptUploaded = false;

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

            renderOpexTable();
        }

        function formatRp(val) {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
        }

        function renderOpexTable() {
            const tbody = document.getElementById("expense-table-body");
            tbody.innerHTML = "";

            let totalExpenseVal = 0;
            opexList.forEach(op => {
                const tr = document.createElement("tr");
                tr.className = "hover:bg-slate-50/30 transition-colors";

                let badgeClass = "bg-amber-50 text-amber-700 border-amber-100/50";
                if (op.status === "approved") {
                    badgeClass = "bg-emerald-50 text-emerald-700 border-emerald-100/50";
                    totalExpenseVal += parseFloat(op.amount || 0);
                } else if (op.status === "rejected") {
                    badgeClass = "bg-rose-50 text-rose-700 border-rose-100/50";
                }

                tr.innerHTML = `
                    <td class="px-6 py-4 text-slate-800 font-semibold">${op.desc}</td>
                    <td class="px-6 py-4 text-slate-500 font-normal">${op.category}</td>
                    <td class="px-6 py-4 text-slate-600 font-medium">${op.allocation === 'Dibagi Rata' ? 'Dibagi Rata' : 'Entitas ' + op.allocation}</td>
                    <td class="px-6 py-4 text-right text-slate-850 font-bold">${formatRp(op.amount)}</td>
                    <td class="px-6 py-4 text-center">
                        <span class="inline-flex items-center gap-1 text-[10px] text-emerald-600 font-bold bg-emerald-50 px-2 py-0.5 rounded border border-emerald-100 select-none">
                            Ada Struk
                        </span>
                    </td>
                    <td class="px-6 py-4 text-center">
                        <span class="inline-flex items-center px-3 py-1 rounded-full ${badgeClass} text-[10px] font-extrabold uppercase tracking-wide">
                            ${op.status === 'approved' ? 'Disetujui' : (op.status === 'rejected' ? 'Ditolak' : 'Pending')}
                        </span>
                    </td>
                `;
                tbody.appendChild(tr);
            });

            document.getElementById('total-expense').innerText = formatRp(totalExpenseVal);
        }

        function previewReceipt(e) {
            const file = e.target.files[0];
            if (!file) return;

            // Update label
            document.getElementById('upload-label').innerText = file.name;

            // Mock values based on form input or default
            const itemName = document.getElementById('desc').value || "PENGELUARAN KHUSUS";
            const itemPrice = parseInt(document.getElementById('amount').value) || 120000;

            const formattedPrice = formatRp(itemPrice);

            // Set to preview mockup
            document.getElementById('preview-item-name').innerText = itemName.toUpperCase();
            document.getElementById('preview-item-price').innerText = formattedPrice;
            document.getElementById('preview-total-price').innerText = formattedPrice;
            document.getElementById('preview-total-paid').innerText = formattedPrice;

            // Toggle view
            document.getElementById('preview-empty').classList.add('hidden');
            document.getElementById('preview-mockup').classList.remove('hidden');
            isReceiptUploaded = true;
        }

        function resetForm() {
            document.getElementById('upload-label').innerText = "Pilih Foto Struk...";
            document.getElementById('preview-empty').classList.remove('hidden');
            document.getElementById('preview-mockup').classList.add('hidden');
            isReceiptUploaded = false;
        }

        function saveExpense(e) {
            e.preventDefault();
            const desc = document.getElementById('desc').value.trim();
            const category = document.getElementById('category').value;
            const amount = parseInt(document.getElementById('amount').value);
            const allocation = document.getElementById('allocation').value;

            if (!desc || !category || isNaN(amount) || !allocation) return;

            const formattedAmount = formatRp(amount);

            // Save to localStorage
            const now = new Date();
            const newExpense = {
                id: Date.now(),
                date: now.toISOString().split('T')[0],
                desc: desc,
                category: category,
                amount: amount,
                allocation: allocation,
                status: "pending",
                timestamp: now.toLocaleString('id-ID')
            };

            opexList.unshift(newExpense);
            localStorage.setItem("bengkel_opex", JSON.stringify(opexList));

            // Audit log
            const currentUser = JSON.parse(localStorage.getItem("bengkel_current_user") || '{"username": "kasir_bengkel"}');
            const auditLogs = JSON.parse(localStorage.getItem("bengkel_audit_logs") || "[]");
            auditLogs.unshift({
                timestamp: now.toLocaleString('id-ID'),
                user: currentUser.username,
                action: "Pengajuan OPEX",
                details: `Mengajukan opex "${desc}" senilai ${formattedAmount} (Pending)`
            });
            localStorage.setItem("bengkel_audit_logs", JSON.stringify(auditLogs));

            renderOpexTable();

            // Reset form
            document.getElementById('expense-form').reset();
            resetForm();

            // Toast message
            showToast(`Pengeluaran sebesar ${formattedAmount} berhasil diajukan & berstatus PENDING!`);
        }

        function showToast(message) {
            const toast = document.getElementById('toast');
            document.getElementById('toast-message').innerText = message;
            toast.classList.remove('hidden');
            setTimeout(() => {
                toast.classList.add('hidden');
            }, 3000);
        }
    </script>
    @include('partials.footer-scripts')
</body>
</html>
