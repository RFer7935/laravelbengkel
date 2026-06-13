@include('partials.head', ['title' => 'Penerimaan Barang - Bengkel Pro', 'allowedRoles' => ['admin', 'gudang']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- LEFT SIDEBAR -->
    @include('partials.sidebar-warehouse', ['active' => 'penerimaan'])

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-warehouse', ['title' => 'Penerimaan Barang (Bon Beli)'])

        <!-- Content Body -->
        <div class="p-8 space-y-6">
            
            <!-- Main Form Card (Bon Info & Entity Owner) -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-6">
                <div class="flex items-center gap-2 border-b border-slate-100 pb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5A3.375 3.375 0 0 0 10.125 2.25H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z" />
                    </svg>
                    <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Informasi Dokumen Bon Pembelian</h2>
                </div>

                <!-- Form Fields Grid -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <!-- 1. Nomor Bon -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Nomor Bon Pembelian</label>
                        <input type="text" id="no_bon" value="BON-20260525-001" required readonly
                            class="w-full bg-[#EFF2F6] border-0 rounded-xl px-4 py-3 text-sm font-extrabold text-slate-500 tracking-wider focus:outline-none">
                    </div>

                    <!-- 2. Supplier -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Supplier</label>
                        <div class="relative">
                            <select id="supplier_select" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                                <option value="PT Astra Otoparts">PT Astra Otoparts</option>
                                <option value="Sinar Jaya Motor">Sinar Jaya Motor</option>
                                <option value="Yamaha Genuine Parts">Yamaha Genuine Parts</option>
                            </select>
                            <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                </svg>
                            </span>
                        </div>
                    </div>

                    <!-- 3. Entitas Pemilik (Andi / Budi / Ceci - M1-1) -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Entitas Pemilik (Owner)</label>
                        <div class="grid grid-cols-3 gap-2" id="entitas_tabs">
                            <button onclick="selectEntitas('Andi')" id="btn_Andi" class="py-2.5 text-xs font-bold rounded-xl border-2 border-emerald-600 bg-emerald-50 text-emerald-800 transition-all focus:outline-none">Andi</button>
                            <button onclick="selectEntitas('Budi')" id="btn_Budi" class="py-2.5 text-xs font-bold rounded-xl border border-slate-200 bg-white text-slate-600 hover:border-slate-350 transition-all focus:outline-none">Budi</button>
                            <button onclick="selectEntitas('Ceci')" id="btn_Ceci" class="py-2.5 text-xs font-bold rounded-xl border border-slate-200 bg-white text-slate-600 hover:border-slate-350 transition-all focus:outline-none">Ceci</button>
                        </div>
                        <input type="hidden" id="entitas_pemilik" value="Andi">
                    </div>
                </div>
            </div>

            <!-- Item Input Card -->
            <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)] space-y-6">
                <div class="flex items-center gap-2 border-b border-slate-100 pb-4">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v6m3-3H9m12 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                    <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Pilih & Konversi Suku Cadang</h2>
                </div>

                <!-- Input Row -->
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-4 items-end text-left">
                    
                    <!-- 1. Produk -->
                    <div class="lg:col-span-2">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Nama Sparepart</label>
                        <select id="prod_select" onchange="updateProductDetails()" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                            <option value="Oli Shell Advance Ultra" data-sku="SL-ADV-001" data-base="Liter" data-conv="10">Oli Shell Advance Ultra</option>
                            <option value="Brake Pad Honda Vario" data-sku="BP-VAR-150" data-base="Pcs" data-conv="1">Brake Pad Honda Vario</option>
                            <option value="Rantai Motor DID" data-sku="RT-DID-110" data-base="Pcs" data-conv="1">Rantai Motor DID</option>
                            <option value="Filter Udara Honda" data-sku="FL-HON-VAR" data-base="Pcs" data-conv="1">Filter Udara Honda</option>
                        </select>
                    </div>

                    <!-- 2. Qty Masuk -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Jumlah</label>
                        <input type="number" id="qty_masuk" value="1" min="1" oninput="calculateConversion()"
                            class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2 text-xs font-extrabold text-slate-800 focus:outline-none focus:border-emerald-600">
                    </div>

                    <!-- 3. Satuan Masuk -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Satuan</label>
                        <select id="satuan_masuk" onchange="calculateConversion()" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                            <option value="Dus">Dus</option>
                            <option value="Karton">Karton</option>
                            <option value="Pcs">Pcs / Liter</option>
                        </select>
                    </div>

                    <!-- 4. Hasil Konversi (Auto calculation - M2-B4) -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Hasil Konversi</label>
                        <input type="text" id="hasil_konversi" value="10 Liter" readonly
                            class="w-full bg-slate-100 border-0 rounded-xl px-3 py-2 text-xs font-extrabold text-slate-500">
                    </div>

                    <!-- 5. Lokasi Simpan / Rak -->
                    <div>
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Lokasi Rak</label>
                        <select id="rak_select" class="w-full bg-white border border-slate-200 rounded-xl px-3 py-2.5 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                            <option value="Rak A-1">Rak A-1</option>
                            <option value="Rak A-2">Rak A-2</option>
                            <option value="Rak B-1">Rak B-1</option>
                            <option value="Rak B-3">Rak B-3</option>
                            <option value="Rak C-1">Rak C-1</option>
                        </select>
                    </div>
                </div>

                <!-- Input Row 2 (Batch Code & Add Button) -->
                <div class="grid grid-cols-1 md:grid-cols-3 gap-6 pt-2 items-end">
                    <!-- Batch Code (Auto generated - M1-2) -->
                    <div class="md:col-span-2">
                        <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Kode Batch Penerimaan (Auto)</label>
                        <input type="text" id="kode_batch" value="BCH-SL-ADV-001-20260525" readonly
                            class="w-full bg-slate-100 border-0 rounded-xl px-4 py-2.5 text-xs font-extrabold text-slate-600 tracking-wider">
                    </div>
                    <!-- Add Button -->
                    <div>
                        <button type="button" onclick="addItemToTable()"
                            class="w-full bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-2.5 px-4 rounded-xl text-xs flex items-center justify-center gap-1.5 transition-all cursor-pointer">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                            </svg>
                            <span>Tambah Item</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Table Card: Items List -->
            <div class="bg-white border border-slate-100 rounded-3xl shadow-[0_4px_20px_rgba(15,23,42,0.02)] overflow-hidden">
                <div class="p-6 border-b border-slate-100 flex justify-between items-center">
                    <h3 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Daftar Item yang Diterima</h3>
                    <span class="text-xs text-slate-400 font-semibold" id="item_count">2 Item terdaftar</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full border-collapse text-left text-xs text-slate-600">
                        <thead>
                            <tr class="bg-slate-50/50 border-b border-slate-100 text-[10px] font-bold text-slate-400 tracking-wider uppercase select-none">
                                <th class="px-6 py-4">No.</th>
                                <th class="px-6 py-4">Nama Produk / SKU</th>
                                <th class="px-6 py-4">Qty Masuk</th>
                                <th class="px-6 py-4">Hasil Konversi</th>
                                <th class="px-6 py-4">Kode Batch</th>
                                <th class="px-6 py-4">Lokasi Rak</th>
                                <th class="px-6 py-4 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-50 font-medium" id="items_tbody">
                            <!-- Pre-filled Row 1 -->
                            <tr class="hover:bg-slate-50/40 transition-colors">
                                <td class="px-6 py-4 text-slate-400 font-normal">1</td>
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-800">Oli Shell Advance Ultra</div>
                                    <div class="text-[10px] text-slate-400 mt-0.5">SL-ADV-001</div>
                                </td>
                                <td class="px-6 py-4">2 Dus</td>
                                <td class="px-6 py-4 font-bold text-emerald-800">20 Liter</td>
                                <td class="px-6 py-4 text-slate-500 font-mono">BCH-SL-ADV-001-20260525</td>
                                <td class="px-6 py-4 text-slate-800">Rak A-1</td>
                                <td class="px-6 py-4 text-center">
                                    <button class="text-red-600 hover:text-red-750 font-bold focus:outline-none">Hapus</button>
                                </td>
                            </tr>
                            <!-- Pre-filled Row 2 -->
                            <tr class="hover:bg-slate-50/40 transition-colors">
                                <td class="px-6 py-4 text-slate-400 font-normal">2</td>
                                <td class="px-6 py-4">
                                    <div class="font-bold text-slate-800">Brake Pad Honda Vario</div>
                                    <div class="text-[10px] text-slate-400 mt-0.5">BP-VAR-150</div>
                                </td>
                                <td class="px-6 py-4">50 Pcs</td>
                                <td class="px-6 py-4 font-bold text-emerald-800">50 Pcs</td>
                                <td class="px-6 py-4 text-slate-500 font-mono">BCH-BP-VAR-150-20260525</td>
                                <td class="px-6 py-4 text-slate-800">Rak B-3</td>
                                <td class="px-6 py-4 text-center">
                                    <button class="text-red-600 hover:text-red-750 font-bold focus:outline-none">Hapus</button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Submit Panel -->
            <div class="flex justify-end gap-3">
                <a href="{{ route('dashboard.warehouse') }}" class="px-6 py-3 border border-slate-200 hover:bg-slate-50 rounded-xl font-bold text-xs text-slate-650 transition-all">
                    Batal
                </a>
                <button type="button" onclick="submitPenerimaan()"
                    class="bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-3 px-8 rounded-xl text-xs shadow-md shadow-emerald-950/10 hover:shadow-lg transition-all cursor-pointer">
                    Simpan & Daftarkan Stok
                </button>
            </div>
        </div>
    </main>

    <!-- JS Logic for dynamic tabs & conversions -->
    <script>
        let addedItems = [
            {
                prodName: "Oli Shell Advance Ultra",
                productId: "shell",
                sku: "SL-ADV-001",
                qty: 2,
                unit: "Dus",
                conversionQty: 20,
                baseUnit: "Liter",
                batchCode: "BCH-SL-ADV-001-A-20260525",
                rakLocation: "Rak A-1",
                buyPrice: 120000,
                entity: "Andi"
            },
            {
                prodName: "Brake Pad Honda Vario",
                productId: "pad",
                sku: "BP-VAR-150",
                qty: 50,
                unit: "Pcs",
                conversionQty: 50,
                baseUnit: "Pcs",
                batchCode: "BCH-BP-VAR-150-A-20260525",
                rakLocation: "Rak B-3",
                buyPrice: 35000,
                entity: "Andi"
            }
        ];

        function selectEntitas(owner) {
            // Update hidden input
            document.getElementById('entitas_pemilik').value = owner;

            // Reset buttons
            const entities = ['Andi', 'Budi', 'Ceci'];
            entities.forEach(ent => {
                const btn = document.getElementById('btn_' + ent);
                btn.className = "py-2.5 text-xs font-bold rounded-xl border border-slate-200 bg-white text-slate-600 hover:border-slate-350 transition-all focus:outline-none";
            });

            // Highlight selected
            const activeBtn = document.getElementById('btn_' + owner);
            activeBtn.className = "py-2.5 text-xs font-bold rounded-xl border-2 border-emerald-600 bg-emerald-50 text-emerald-800 transition-all focus:outline-none";
            
            // Re-generate batch code to include owner initial
            updateProductDetails();
        }

        function updateProductDetails() {
            const prodSelect = document.getElementById('prod_select');
            const selectedOpt = prodSelect.options[prodSelect.selectedIndex];
            
            const sku = selectedOpt.getAttribute('data-sku');
            const owner = document.getElementById('entitas_pemilik').value;
            const ownerInitial = owner.substring(0, 1).toUpperCase();

            // Set auto batch code (Batch - SKU - OwnerInitial - Date)
            const dateStr = "20260525";
            document.getElementById('kode_batch').value = `BCH-${sku}-${ownerInitial}-${dateStr}`;

            calculateConversion();
        }

        function calculateConversion() {
            const prodSelect = document.getElementById('prod_select');
            const selectedOpt = prodSelect.options[prodSelect.selectedIndex];
            const baseUnit = selectedOpt.getAttribute('data-base');
            const convFactor = parseInt(selectedOpt.getAttribute('data-conv'));

            const qty = parseInt(document.getElementById('qty_masuk').value) || 0;
            const unit = document.getElementById('satuan_masuk').value;

            let finalQty = qty;
            if (unit === 'Dus') {
                finalQty = qty * convFactor * 10; // Dus = 10x Carton factor
            } else if (unit === 'Karton') {
                finalQty = qty * convFactor * 5;  // Karton = 5x factor
            }

            document.getElementById('hasil_konversi').value = `${finalQty} ${baseUnit}`;
        }

        function renderTable() {
            const tbody = document.getElementById('items_tbody');
            tbody.innerHTML = "";
            addedItems.forEach((item, index) => {
                const newRow = document.createElement('tr');
                newRow.className = "hover:bg-slate-50/40 transition-colors";
                newRow.innerHTML = `
                    <td class="px-6 py-4 text-slate-400 font-normal">${index + 1}</td>
                    <td class="px-6 py-4">
                        <div class="font-bold text-slate-800">${item.prodName}</div>
                        <div class="text-[10px] text-slate-400 mt-0.5">${item.sku}</div>
                    </td>
                    <td class="px-6 py-4">${item.qty} ${item.unit}</td>
                    <td class="px-6 py-4 font-bold text-emerald-800">${item.conversionQty} ${item.baseUnit}</td>
                    <td class="px-6 py-4 text-slate-500 font-mono">${item.batchCode}</td>
                    <td class="px-6 py-4 text-slate-800">${item.rakLocation}</td>
                    <td class="px-6 py-4 text-center">
                        <button type="button" onclick="removeItem(${index})" class="text-rose-600 hover:text-rose-800 font-bold focus:outline-none cursor-pointer">Hapus</button>
                    </td>
                `;
                tbody.appendChild(newRow);
            });
            document.getElementById('item_count').innerText = `${addedItems.length} Item terdaftar`;
        }

        function removeItem(index) {
            addedItems.splice(index, 1);
            renderTable();
        }

        function addItemToTable() {
            const prodSelect = document.getElementById('prod_select');
            const selectedOpt = prodSelect.options[prodSelect.selectedIndex];
            const prodName = prodSelect.value;
            const sku = selectedOpt.getAttribute('data-sku');
            const baseUnit = selectedOpt.getAttribute('data-base');
            const convFactor = parseInt(selectedOpt.getAttribute('data-conv'));

            const qty = parseInt(document.getElementById('qty_masuk').value) || 0;
            const unit = document.getElementById('satuan_masuk').value;
            const batchCode = document.getElementById('kode_batch').value;
            const rakLocation = document.getElementById('rak_select').value;
            const entity = document.getElementById('entitas_pemilik').value;

            let conversionQty = qty;
            if (unit === 'Dus') {
                conversionQty = qty * convFactor * 10;
            } else if (unit === 'Karton') {
                conversionQty = qty * convFactor * 5;
            }

            // Map product name to products array id
            let productId = "shell";
            let buyPrice = 120000;
            if (prodName.toLowerCase().includes("shell")) {
                productId = "shell";
                buyPrice = 120000;
            } else if (prodName.toLowerCase().includes("vario") || prodName.toLowerCase().includes("pad")) {
                productId = "pad";
                buyPrice = 35000;
            } else if (prodName.toLowerCase().includes("did") || prodName.toLowerCase().includes("rantai")) {
                productId = "rantai";
                buyPrice = 200000;
            } else if (prodName.toLowerCase().includes("filter") || prodName.toLowerCase().includes("honda")) {
                productId = "filter";
                buyPrice = 28000;
            }

            addedItems.push({
                prodName,
                productId,
                sku,
                qty,
                unit,
                conversionQty,
                baseUnit,
                batchCode,
                rakLocation,
                buyPrice,
                entity
            });

            renderTable();
        }

        function submitPenerimaan() {
            if (addedItems.length === 0) {
                alert("Daftar item kosong!");
                return;
            }

            let products = JSON.parse(localStorage.getItem("bengkel_products") || "[]");
            if (products.length === 0) {
                const defaultProducts = [
                    { id: "shell", name: "Oli Shell Advance 10W-40", sku: "SKU-SHELL-01", barcode: "88012345", category: "Oli Mesin", rak: "Rak A-1", stock: 24, min: 2, motor: "Vario 150, Beat", alias: "oli shell, pelumas shell", buyPrice: 120000, t1: 165000, t2: 155000, t3: 145000, t4: 135000 },
                    { id: "pad", name: "Brake Pad Honda Vario Depan", sku: "SKU-HON-PAD01", barcode: "88056789", category: "Kampas Rem", rak: "Rak A-2", stock: 12, min: 2, motor: "Vario 125, Vario 150", alias: "rem vario, kampas rem depan", buyPrice: 35000, t1: 55000, t2: 50000, t3: 45000, t4: 40000 },
                    { id: "rantai", name: "Rantai Motor Honda Tiger", sku: "SKU-HON-RNT01", barcode: "88022334", category: "Transmisi", rak: "Rak C-1", stock: 2, min: 1, motor: "Tiger, GL Pro", alias: "rantai tiger, chain tiger", buyPrice: 200000, t1: 285000, t2: 270000, t3: 255000, t4: 240000 },
                    { id: "aki", name: "Aki GS Astra Dry MF", sku: "SKU-GS-ASTRA01", barcode: "88077889", category: "Kelistrikan", rak: "Rak B-1", stock: 0, min: 1, motor: "NMax, PCX", alias: "aki gs, aki kering nmax", buyPrice: 220000, t1: 285000, t2: 270000, t3: 255000, t4: 240000 },
                    { id: "pirelli", name: "Ban Pirelli Diablo Rosso 90/80", sku: "SKU-PIR-Rosso01", barcode: "88099887", category: "Ban & Velg", rak: "Rak B-1", stock: 8, min: 2, motor: "Vario, Mio, Beat", alias: "ban pirelli, ban balap rosso", buyPrice: 260000, t1: 340000, t2: 320000, t3: 300000, t4: 280000 },
                    { id: "filter", name: "Filter Udara Honda Genuine", sku: "SKU-HON-FLT01", barcode: "88044556", category: "Suku Cadang", rak: "Rak A-2", stock: 15, min: 3, motor: "Vario 150, PCX 150", alias: "saringan udara, filter vario", buyPrice: 28000, t1: 45000, t2: 40000, t3: 36000, t4: 32000 }
                ];
                products = defaultProducts;
            }

            const batches = JSON.parse(localStorage.getItem("bengkel_batches") || "[]");

            addedItems.forEach(item => {
                batches.push({
                    id: item.batchCode,
                    productId: item.productId,
                    entity: item.entity,
                    qty: item.conversionQty,
                    remaining: item.conversionQty,
                    buyPrice: item.buyPrice,
                    date: new Date().toISOString().split('T')[0],
                    supplier: document.getElementById("supplier_select").value,
                    rak: item.rakLocation
                });

                const p = products.find(prod => prod.id === item.productId);
                if (p) {
                    p.stock += item.conversionQty;
                }
            });

            localStorage.setItem("bengkel_batches", JSON.stringify(batches));
            localStorage.setItem("bengkel_products", JSON.stringify(products));

            // Audit Log
            const auditLogs = JSON.parse(localStorage.getItem("bengkel_audit_logs") || "[]");
            const current_user = JSON.parse(localStorage.getItem("bengkel_current_user") || '{"username": "gudang_bengkel"}');
            auditLogs.unshift({
                timestamp: new Date().toLocaleString('id-ID'),
                user: current_user.username,
                action: "Penerimaan Barang",
                details: `Bon ${document.getElementById("no_bon").value} - Mendaftarkan ${addedItems.length} item stok baru.`
            });
            localStorage.setItem("bengkel_audit_logs", JSON.stringify(auditLogs));

            alert("Penerimaan barang berhasil disimpan dan didaftarkan ke stok entitas!");
            window.location.href = "{{ route('dashboard.warehouse') }}";
        }

        // Initialize details on load
        document.addEventListener('DOMContentLoaded', function() {
            updateProductDetails();
            renderTable();
        });
    </script>
    @include('partials.footer-scripts')
</body>
</html>
