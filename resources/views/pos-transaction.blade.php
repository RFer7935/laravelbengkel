@include('partials.head', ['title' => 'Point of Sale - Bengkel Pro', 'allowedRoles' => ['admin', 'kasir']])
<body class="h-full bg-slate-50 flex overflow-hidden">

    <!-- SIDEBAR WRAPPERS -->
    <div id="sidebar-admin-wrapper" class="hidden h-full flex shrink-0">
        @include('partials.sidebar-admin', ['active' => 'pos'])
    </div>
    <div id="sidebar-kasir-wrapper" class="hidden h-full flex shrink-0">
        @include('partials.sidebar-cashier', ['active' => 'pos'])
    </div>

    <!-- MAIN CONTENT AREA -->
    <main class="flex-1 flex flex-col min-w-0 overflow-y-auto">
        <!-- Top Bar Header -->
        @include('partials.header-cashier', ['is_pos' => true])

        <!-- Content Body (2-Column Layout) -->
        <div class="p-8 grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
            
            <!-- LEFT COLUMN: Customer Info, Mechanics & Product Catalog (8/12 width) -->
            <div class="lg:col-span-8 space-y-6">
                
                <!-- TOP ROW: Customer Info & Mechanics side-by-side -->
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
                
                <!-- Card 1: Informasi Pelanggan -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <div class="flex items-center gap-2 mb-6">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z" />
                        </svg>
                        <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Informasi Pelanggan</h2>
                    </div>

                    <!-- Tabs -->
                    <div class="flex border-b border-slate-100 mb-5 text-xs font-bold text-slate-400">
                        <button class="pb-2.5 pr-4 border-b-2 border-emerald-600 text-emerald-800 focus:outline-none">Umum</button>
                        <button class="pb-2.5 px-4 focus:outline-none hover:text-slate-600">Bengkel</button>
                        <button class="pb-2.5 pl-4 focus:outline-none hover:text-slate-600">Langganan</button>
                    </div>

                    <!-- Inputs -->
                    <div class="space-y-4">
                        <div>
                            <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Pilih Pelanggan / Toko</label>
                            <div class="relative">
                                <select id="pos-customer-select" onchange="onCustomerSelectChange()"
                                    class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-bold text-slate-800 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                                    <!-- Populated dynamically -->
                                </select>
                                <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                    </svg>
                                </span>
                            </div>
                            <!-- Price Tier Badge -->
                            <div class="mt-2 flex items-center justify-between">
                                <span class="text-[9px] text-slate-400 font-bold uppercase tracking-wider">Tier Harga Aktif</span>
                                <span id="pos-tier-badge" class="inline-flex items-center px-2.5 py-0.5 rounded-full border text-[9px] font-extrabold uppercase tracking-wide bg-slate-50 text-slate-600 border-slate-200">
                                    Tier 1 - Eceran Aktif
                                </span>
                            </div>
                        </div>
                        <div>
                            <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Plat Nomor</label>
                            <input type="text" id="pos-plate-number" value="B 1234 ABC" required
                                class="w-full bg-[#EFF2F6] border-0 rounded-xl px-4 py-3 text-sm font-extrabold text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-emerald-600 tracking-wider">
                        </div>
                        <div>
                            <label class="block text-[10px] font-extrabold text-slate-400 uppercase tracking-wider mb-2">Jenis Motor</label>
                            <div class="relative">
                                <select id="pos-motor-type" class="w-full bg-white border border-slate-200 rounded-xl px-4 py-3 text-xs font-semibold text-slate-700 focus:outline-none focus:border-emerald-600 appearance-none cursor-pointer">
                                    <option value="Honda Vario 150" selected>Honda Vario 150</option>
                                    <option value="Yamaha NMax 155">Yamaha NMax 155</option>
                                    <option value="Suzuki Satria F150">Suzuki Satria F150</option>
                                    <option value="Honda Beat">Honda Beat</option>
                                </select>
                                <span class="absolute right-4 top-1/2 -translate-y-1/2 text-slate-400 pointer-events-none">
                                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="m19.5 8.25-7.5 7.5-7.5-7.5" />
                                    </svg>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Card 2: Mekanik Bertugas -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <div class="flex items-center gap-2 mb-6">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 17.25 21A2.652 2.652 0 0 0 21 17.25l-5.877-5.877M11.42 15.17l2.496-3.03c.317-.384.74-.626 1.208-.766l.002-.001a1.56 1.56 0 0 1 1.883 1.882l-.001.002c-.14.468-.382.89-.766 1.208l-3.03 2.496ZM11.42 15.17 9.17 11.42m0 0L3.75 6a2.652 2.652 0 0 1 3.75-3.75l5.42 5.42" />
                        </svg>
                        <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Mekanik Bertugas</h2>
                    </div>

                    <!-- Mechanic Cards Grid -->
                    <div id="pos-mechanic-list" class="grid grid-cols-2 gap-3">
                        <!-- Loaded dynamically from attendance log -->
                    </div>
                </div>

                </div> <!-- End of TOP ROW: Customer Info & Mechanics -->

                <!-- BOTTOM ROW: Product Catalog -->
                <!-- Product Catalog Main Card -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    
                    <!-- Search Input -->
                    <div class="relative flex items-center mb-4">
                        <span class="absolute left-4 text-slate-400">
                            <!-- Search Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.637 10.637Z" />
                            </svg>
                        </span>
                        
                        <input type="text" id="catalog-search" oninput="onSearchCatalog()" placeholder="Cari nama sparepart, SKU, alias, atau kompatibilitas motor..."
                            class="w-full pl-11 pr-12 py-3.5 bg-slate-50/50 border border-slate-100 rounded-2xl placeholder-slate-400 text-slate-800 text-sm focus:outline-none focus:border-emerald-600 focus:bg-white transition-all">
                        
                        <span class="absolute right-4 text-emerald-700 cursor-pointer hover:text-emerald-800">
                            <!-- Barcode/Scanner Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 3.75 9.375v-4.5ZM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 0 1-1.125-1.125v-4.5ZM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 13.5 9.375v-4.5Z" />
                            </svg>
                        </span>
                    </div>

                    <!-- Category Pills -->
                    <div id="category-pills" class="flex gap-2 overflow-x-auto pb-2 mb-5 select-none">
                        <!-- Loaded dynamically -->
                    </div>

                    <!-- Product Grid (2 columns matching layout) -->
                    <div id="catalog-grid" class="grid grid-cols-2 lg:grid-cols-3 gap-4">
                        <!-- Loaded dynamically -->
                    </div>
                </div>

            </div> <!-- End of LEFT COLUMN -->

            <!-- RIGHT COLUMN: Shopping Cart & Totals (4/12 width) -->
            <div class="lg:col-span-4 space-y-6">
                
                <!-- Shopping Cart Card -->
                <div class="bg-white border border-slate-100 rounded-3xl p-6 shadow-[0_4px_20px_rgba(15,23,42,0.02)]">
                    <div class="flex items-center justify-between mb-6">
                        <div class="flex items-center gap-2">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 0 0-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.116 60.116 0 0 0-16.536-1.84M7.5 14.25 5.106 5.272M6 20.25a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Zm12.75 0a.75.75 0 1 1-1.5 0 .75.75 0 0 1 1.5 0Z" />
                            </svg>
                            <h2 class="text-sm font-extrabold text-slate-800 uppercase tracking-wider">Keranjang Belanja</h2>
                        </div>
                        <div class="flex gap-2">
                            <button onclick="triggerVoid()" class="inline-flex items-center gap-1 text-[11px] font-bold text-red-600 hover:text-red-700 transition-colors focus:outline-none">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M18.364 18.364A9 9 0 0 0 5.636 5.636m12.728 12.728A9 9 0 0 1 5.636 5.636m12.728 12.728L5.636 5.636" />
                                </svg>
                                <span>Void</span>
                            </button>
                            <button onclick="clearCart()" class="inline-flex items-center gap-1 text-[11px] font-bold text-slate-500 hover:text-slate-600 transition-colors focus:outline-none">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-3.5 h-3.5">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0" />
                                </svg>
                                <span>Bersihkan</span>
                            </button>
                        </div>
                    </div>

                    <!-- Cart Item List -->
                    <div id="cart-items-container" class="space-y-4 max-h-80 overflow-y-auto mb-6 pr-1">
                        <!-- Populated dynamically -->
                    </div>

                    <!-- Totals and discount section -->
                    <div class="border-t border-slate-100 pt-5 space-y-3.5 text-xs font-semibold text-slate-500 font-sans">
                        <div class="flex justify-between">
                            <span>Subtotal</span>
                            <span id="cart-subtotal" class="text-slate-800 font-bold">Rp0</span>
                        </div>
                        <div class="flex justify-between items-center">
                            <span>Diskon Global</span>
                            <div class="flex items-center gap-1.5">
                                <span class="text-slate-400 font-medium">-</span>
                                <input type="number" id="cart-global-discount" oninput="updateTotals()" value="0" min="0" max="100" class="w-12 bg-slate-100 text-slate-700 text-center rounded py-1 px-1 border-0 focus:outline-none focus:ring-1 focus:ring-emerald-600 font-bold">
                                <span class="text-slate-400 font-medium">%</span>
                            </div>
                        </div>
                        <div class="flex justify-between">
                            <span>Pajak (11%)</span>
                            <span id="cart-tax" class="text-slate-800 font-bold">Rp0</span>
                        </div>
                        
                        <div class="border-t border-slate-100 pt-4 flex justify-between items-baseline">
                            <span class="text-sm font-bold text-slate-800">Total</span>
                            <span id="cart-total" class="text-2xl font-black text-emerald-800 font-sans">Rp0</span>
                        </div>
                    </div>

                    <!-- Payment Methods (2 items row) -->
                    <div class="grid grid-cols-2 gap-3 mt-6 font-sans">
                        <!-- Tunai (Active with green border) -->
                        <div id="pay-tunai" onclick="setPaymentMethod('Tunai')" class="border-2 border-emerald-600 bg-emerald-50/20 rounded-2xl p-3 flex flex-col items-center justify-center select-none cursor-pointer transition-all">
                            <!-- Money Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-emerald-700 mb-1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5h16.5M5.25 7.5h13.5m-12 9h10.5M5.25 10.5h13.5m-13.5 3h13.5m-6 3h.008v.008H12v-.008Z" />
                            </svg>
                            <span class="text-xs font-bold text-slate-800">Tunai</span>
                        </div>

                        <!-- QRIS (Inactive) -->
                        <div id="pay-qris" onclick="setPaymentMethod('QRIS')" class="border border-slate-200 bg-white hover:border-slate-300 rounded-2xl p-3 flex flex-col items-center justify-center select-none cursor-pointer transition-all">
                            <!-- QR code Icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5 text-slate-500 mb-1.5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 3.75 9.375v-4.5ZM3.75 14.625c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5a1.125 1.125 0 0 1-1.125-1.125v-4.5ZM13.5 4.875c0-.621.504-1.125 1.125-1.125h4.5c.621 0 1.125.504 1.125 1.125v4.5c0 .621-.504 1.125-1.125 1.125h-4.5A1.125 1.125 0 0 1 13.5 9.375v-4.5Z" />
                            </svg>
                            <span class="text-xs font-bold text-slate-600">QRIS</span>
                        </div>
                    </div>

                    <!-- Submit Button -->
                    <div class="mt-6 font-sans">
                        <button type="button" onclick="processCheckout()" class="w-full bg-[#005D3F] hover:bg-[#004A32] text-white font-bold py-3.5 px-4 rounded-xl flex items-center justify-center gap-2 shadow-lg shadow-emerald-950/15 hover:shadow-xl hover:shadow-emerald-950/20 hover:-translate-y-0.5 active:translate-y-0 transition-all duration-200 cursor-pointer">
                            <!-- Process payment / checkout icon -->
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" class="w-5 h-5">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 8.25h19.5M2.25 9h19.5m-16.5 5.25h6m-6 2.25h3m-5.625-12h14.25c.621 0 1.125.504 1.125 1.125v17.25c0 .621-.504 1.125-1.125 1.125H4.125c-.621 0-1.125-.504-1.125-1.125V3.375c0-.621.504-1.125 1.125-1.125Z" />
                            </svg>
                            <span>Proses Pembayaran</span>
                        </button>
                    </div>

                </div>

            </div>

        </div>
    </main>

    <!-- PREMIUM THERMAL RECEIPT MODAL -->
    <div id="receipt-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-sm rounded-[2rem] shadow-2xl overflow-hidden border border-slate-100 flex flex-col scale-95 transition-all duration-300">
            <!-- Modal Header -->
            <div class="px-6 pt-6 pb-3 flex justify-between items-center border-b border-slate-100">
                <span class="text-xs font-bold text-slate-800 uppercase tracking-wider">Simulasi Struk Cetak</span>
                <button onclick="closeReceiptModal()" class="text-slate-400 hover:text-slate-600 transition-colors">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <!-- Thermal Ticket content -->
            <div class="p-6 overflow-y-auto max-h-[450px]" id="receipt-print-area">
                <div class="border border-slate-200 bg-amber-50/10 p-5 rounded-2xl font-mono text-[11px] text-slate-700 space-y-4 shadow-inner">
                    <div class="text-center border-b border-dashed border-slate-300 pb-3">
                        <h2 class="text-sm font-black text-slate-800">BENGKEL PRO V2.0</h2>
                        <p class="text-[9px] text-slate-500">Jl. Raya Bengkel Kustom No. 88, Tangerang</p>
                        <p class="text-[9px] text-slate-500 mt-1">Telp: 021-99887766</p>
                    </div>
                    
                    <div class="space-y-1 text-[10px]">
                        <div class="flex justify-between"><span>No. Invoice:</span><span id="rec-invoice" class="font-bold">INV-01</span></div>
                        <div class="flex justify-between"><span>Tanggal:</span><span id="rec-date">24 Okt 2023 10:45</span></div>
                        <div class="flex justify-between"><span>Kasir:</span><span>Budi Santoso</span></div>
                        <div class="flex justify-between"><span>Pelanggan:</span><span id="rec-customer" class="font-bold">Umum (Eceran)</span></div>
                        <div class="flex justify-between"><span>Plat Nomor:</span><span id="rec-plate" class="font-bold uppercase">B 1234 ABC</span></div>
                        <div class="flex justify-between"><span>Jenis Motor:</span><span id="rec-motor">Honda Vario 150</span></div>
                        <div class="flex justify-between"><span>Montir:</span><span id="rec-mechanic" class="font-bold">Agus Supriatno</span></div>
                    </div>
                    
                    <div class="border-t border-b border-dashed border-slate-300 py-3 space-y-2" id="rec-items-list">
                        <!-- Items rendered here -->
                    </div>
                    
                    <div class="space-y-1 text-right">
                        <div class="flex justify-between"><span>Subtotal:</span><span id="rec-subtotal">Rp0</span></div>
                        <div class="flex justify-between text-rose-600"><span id="rec-discount-label">Diskon:</span><span id="rec-discount">Rp0</span></div>
                        <div class="flex justify-between"><span>Pajak (11%):</span><span id="rec-tax">Rp0</span></div>
                        <div class="flex justify-between text-xs font-black text-slate-800 pt-1 border-t border-slate-200">
                            <span>TOTAL:</span><span id="rec-total" class="text-emerald-800">Rp0</span>
                        </div>
                    </div>

                    <div class="border-t border-dashed border-slate-300 pt-3 space-y-2">
                        <div class="flex justify-between items-center">
                            <span>Metode:</span>
                            <span class="font-bold animate-pulse text-emerald-800" id="rec-payment-method">Tunai</span>
                        </div>
                        <div class="flex justify-between items-center" id="rec-cash-paid-row">
                            <span>Bayar (Rp):</span>
                            <input type="number" id="receipt-cash-paid" oninput="calculateReceiptChange()" placeholder="Contoh: 150000" class="w-24 text-right bg-white border border-slate-300 rounded px-1.5 py-0.5 text-[11px] font-bold focus:outline-none focus:ring-1 focus:ring-emerald-600">
                        </div>
                        <div class="flex justify-between items-center text-xs font-bold text-slate-800" id="rec-change-row">
                            <span>Kembalian:</span>
                            <span id="receipt-change" class="text-emerald-700">Rp0</span>
                        </div>
                    </div>

                    <div class="text-center text-[9px] text-slate-400 pt-2 border-t border-dashed border-slate-200">
                        * Terima Kasih Atas Kunjungan Anda *<br>
                        Barang yang sudah dibeli tidak dapat ditukar/dikembalikan
                    </div>
                </div>
            </div>
            <!-- Modal Actions -->
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                <button onclick="closeReceiptModal()" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold rounded-xl transition-colors cursor-pointer">
                    Batal
                </button>
                <button onclick="submitReceiptCheckout()" class="bg-[#005D3F] hover:bg-[#004A32] text-white px-5 py-2 text-xs font-bold rounded-xl flex items-center gap-1 transition-all shadow-md cursor-pointer">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5" />
                    </svg>
                    <span>Simpan & Cetak</span>
                </button>
            </div>
        </div>
    </div>

    <!-- VOID TRANSACTION MODAL -->
    <div id="void-modal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white w-full max-w-sm rounded-[2rem] shadow-2xl overflow-hidden border border-slate-100 scale-95 transition-all duration-300">
            <!-- Modal Header -->
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center bg-rose-50/30">
                <div class="flex items-center gap-2">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-5 h-5 text-rose-600">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m0-10.03V12m0 0v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                    </svg>
                    <h3 class="text-sm font-extrabold text-rose-900 uppercase tracking-wide">Otorisasi Void POS</h3>
                </div>
                <button onclick="closeVoidModal()" class="text-slate-400 hover:text-slate-600 transition-colors">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2.5" stroke="currentColor" class="w-4 h-4">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12" />
                    </svg>
                </button>
            </div>
            <!-- Modal Body -->
            <div class="p-6 space-y-4">
                <div>
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">PIN Otorisasi Kasir / Owner</label>
                    <input type="password" id="void-pin" placeholder="PIN Otorisasi (Default: 1234)"
                        class="w-full bg-[#EFF2F6] border-0 rounded-xl px-4 py-3 text-sm font-extrabold text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-rose-600 text-center tracking-widest">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Alasan Pembatalan (Void Reason)</label>
                    <textarea id="void-reason" rows="3" placeholder="Tulis alasan pembatalan..." required
                        class="w-full bg-[#EFF2F6] border-0 rounded-xl px-4 py-3 text-xs font-semibold text-slate-800 placeholder-slate-400 focus:outline-none focus:ring-1 focus:ring-rose-600"></textarea>
                </div>
            </div>
            <!-- Modal Actions -->
            <div class="px-6 py-4 border-t border-slate-100 bg-slate-50 flex justify-end gap-2">
                <button onclick="closeVoidModal()" class="px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 text-xs font-bold rounded-xl transition-colors cursor-pointer">
                    Batal
                </button>
                <button onclick="submitVoidTransaction()" class="bg-rose-600 hover:bg-rose-700 text-white px-5 py-2 text-xs font-bold rounded-xl flex items-center gap-1 transition-all shadow-md cursor-pointer">
                    <span>Konfirmasi Void</span>
                </button>
            </div>
        </div>
    </div>

    <!-- Toast Alert -->
    <div id="toast" class="hidden fixed bottom-5 right-5 z-50 flex items-center gap-3 bg-slate-900 text-white px-5 py-3.5 rounded-2xl shadow-xl transition-all duration-300">
        <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
        <span id="toast-message" class="text-sm font-semibold">Tindakan berhasil!</span>
    </div>

    <!-- JS POS Dynamic engine -->
    <script>
        const defaultProducts = [
            { id: "shell", name: "Oli Shell Advance 10W-40", sku: "SKU-SHELL-01", barcode: "88012345", category: "Oli Mesin", rak: "Rak A-1", stock: 24, min: 2, motor: "Vario 150, Beat", alias: "oli shell, pelumas shell", buyPrice: 120000, t1: 165000, t2: 155000, t3: 145000, t4: 135000 },
            { id: "pad", name: "Brake Pad Honda Vario Depan", sku: "SKU-HON-PAD01", barcode: "88056789", category: "Kampas Rem", rak: "Rak A-2", stock: 12, min: 2, motor: "Vario 125, Vario 150", alias: "rem vario, kampas rem depan", buyPrice: 35000, t1: 55000, t2: 50000, t3: 45000, t4: 40000 },
            { id: "rantai", name: "Rantai Motor Honda Tiger", sku: "SKU-HON-RNT01", barcode: "88022334", category: "Transmisi", rak: "Rak C-1", stock: 2, min: 1, motor: "Tiger, GL Pro", alias: "rantai tiger, chain tiger", buyPrice: 200000, t1: 285000, t2: 270000, t3: 255000, t4: 240000 },
            { id: "aki", name: "Aki GS Astra Dry MF", sku: "SKU-GS-ASTRA01", barcode: "88077889", category: "Kelistrikan", rak: "Rak B-1", stock: 0, min: 1, motor: "NMax, PCX", alias: "aki gs, aki kering nmax", buyPrice: 220000, t1: 285000, t2: 270000, t3: 255000, t4: 240000 },
            { id: "pirelli", name: "Ban Pirelli Diablo Rosso 90/80", sku: "SKU-PIR- Rosso01", barcode: "88099887", category: "Ban & Velg", rak: "Rak B-1", stock: 8, min: 2, motor: "Vario, Mio, Beat", alias: "ban pirelli, ban balap rosso", buyPrice: 260000, t1: 340000, t2: 320000, t3: 300000, t4: 280000 },
            { id: "filter", name: "Filter Udara Honda Genuine", sku: "SKU-HON-FLT01", barcode: "88044556", category: "Suku Cadang", rak: "Rak A-2", stock: 15, min: 3, motor: "Vario 150, PCX 150", alias: "saringan udara, filter vario", buyPrice: 28000, t1: 45000, t2: 40000, t3: 36000, t4: 32000 }
        ];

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

        let products = [];
        let customers = [];
        let cart = [];
        let selectedCustomer = null;
        let selectedMechanic = "";
        let selectedCategory = "Semua";
        let searchQuery = "";
        let paymentMethod = "Tunai";

        document.addEventListener("DOMContentLoaded", () => {
            // Check active session & role
            const role = localStorage.getItem("bengkel_role") || "kasir";
            if (role === "gudang") {
                window.location.href = "{{ route('dashboard.warehouse') }}";
                return;
            }

            if (role === "admin") {
                document.getElementById("sidebar-admin-wrapper").classList.remove("hidden");
            } else {
                document.getElementById("sidebar-kasir-wrapper").classList.remove("hidden");
            }

            // Load products
            const storedProds = localStorage.getItem("bengkel_products");
            if (storedProds) {
                products = JSON.parse(storedProds);
            } else {
                products = defaultProducts;
                localStorage.setItem("bengkel_products", JSON.stringify(products));
            }

            // Load customers
            const storedCusts = localStorage.getItem("bengkel_customers");
            if (storedCusts) {
                customers = JSON.parse(storedCusts);
            } else {
                customers = defaultCustomers;
                localStorage.setItem("bengkel_customers", JSON.stringify(customers));
            }

            // Init customer select
            initCustomerSelect();

            // Init mechanics list
            renderMechanics();

            // Init category pills
            renderCategoryPills();

            // Init catalog grid
            renderCatalog();

            // Init empty cart
            renderCart();
        });

        function renderSidebar() {
            // No-op (handled by layout wrappers and partials)
        }


        function initCustomerSelect() {
            const select = document.getElementById("pos-customer-select");
            select.innerHTML = "";

            customers.forEach(c => {
                const option = document.createElement("option");
                option.value = c.id;
                const tierLabel = c.tier === 4 ? "Dealer" : (c.tier === 3 ? "Agen" : (c.tier === 2 ? "Grosir" : "Eceran"));
                option.text = `${c.name} (${tierLabel})`;
                select.appendChild(option);
            });

            // Set default customer
            if (customers.length > 0) {
                selectedCustomer = customers[0];
                select.value = selectedCustomer.id;
                onCustomerSelectChange();
            }
        }

        function onCustomerSelectChange() {
            const custId = document.getElementById("pos-customer-select").value;
            selectedCustomer = customers.find(c => c.id === custId);
            
            // Update badge
            const badge = document.getElementById("pos-tier-badge");
            const tier = selectedCustomer ? parseInt(selectedCustomer.tier) : 1;
            
            let tierName = "Tier 1 - Eceran Aktif";
            let tierColor = "bg-slate-50 text-slate-600 border-slate-200";
            if (tier === 4) {
                tierName = "Tier 4 - Dealer Aktif";
                tierColor = "bg-indigo-50 text-indigo-700 border-indigo-100";
            } else if (tier === 3) {
                tierName = "Tier 3 - Agen Aktif";
                tierColor = "bg-sky-50 text-sky-700 border-sky-100";
            } else if (tier === 2) {
                tierName = "Tier 2 - Grosir Aktif";
                tierColor = "bg-amber-50 text-amber-700 border-amber-100";
            }
            
            badge.className = `inline-flex items-center px-2.5 py-0.5 rounded-full border text-[9px] font-extrabold uppercase tracking-wide ${tierColor}`;
            badge.innerText = tierName;
            
            // Recalculate cart prices
            recalculateCartPrices();
            
            // Rerender catalog to show tier-specific prices
            renderCatalog();
        }

        function getProductPriceForActiveTier(p) {
            if (!selectedCustomer) return p.t1;
            const tier = parseInt(selectedCustomer.tier);
            if (tier === 4) return p.t4;
            if (tier === 3) return p.t3;
            if (tier === 2) return p.t2;
            return p.t1;
        }

        function recalculateCartPrices() {
            cart.forEach(item => {
                item.price = getProductPriceForActiveTier(item.product);
            });
            renderCart();
        }

        function renderMechanics() {
            const list = document.getElementById("pos-mechanic-list");
            list.innerHTML = "";
            
            const stored = localStorage.getItem("bengkel_attendance");
            let activeMechs = [];
            if (stored) {
                const attendance = JSON.parse(stored);
                activeMechs = attendance.filter(item => {
                    const isMech = ["Andi Pratama", "Budi Setiawan", "Ceci Lestari", "Doni Nugroho", "Eko Prasetyo"].includes(item.name);
                    return item.status === "Hadir" && isMech;
                });
            }
            
            if (activeMechs.length === 0) {
                activeMechs = [
                    { name: "Andi Pratama", status: "Hadir" },
                    { name: "Budi Setiawan", status: "Hadir" },
                    { name: "Ceci Lestari", status: "Hadir" }
                ];
            }
            
            activeMechs.forEach((m, idx) => {
                const isSelected = selectedMechanic === m.name || (idx === 0 && !selectedMechanic);
                if (idx === 0 && !selectedMechanic) {
                    selectedMechanic = m.name;
                }
                
                let imgUrl = "https://images.unsplash.com/photo-1500648767791-00dcc994a43e?auto=format&fit=crop&w=100&q=80";
                if (m.name.includes("Budi")) {
                    imgUrl = "https://images.unsplash.com/photo-1542909168-82c3e7fdca5c?auto=format&fit=crop&w=100&q=80";
                } else if (m.name.includes("Ceci")) {
                    imgUrl = "https://images.unsplash.com/photo-1494790108377-be9c29b29330?auto=format&fit=crop&w=100&q=80";
                } else if (m.name.includes("Doni")) {
                    imgUrl = "https://images.unsplash.com/photo-1472099645785-5658abf4ff4e?auto=format&fit=crop&w=100&q=80";
                }
                
                const activeClass = isSelected ? 'border-2 border-emerald-600 bg-emerald-50/20' : 'border border-slate-200 bg-white hover:border-slate-300';
                
                const card = document.createElement("div");
                card.className = `${activeClass} rounded-2xl p-3 text-center flex flex-col items-center select-none cursor-pointer transition-all`;
                card.onclick = () => selectMechanic(m.name);
                
                card.innerHTML = `
                    <div class="w-10 h-10 rounded-full overflow-hidden border border-slate-100 mb-2">
                        <img src="${imgUrl}" alt="${m.name}" class="w-full h-full object-cover">
                    </div>
                    <span class="text-[10px] font-bold text-slate-800 leading-none truncate w-full">${m.name}</span>
                    <span class="text-[8px] font-semibold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded-full mt-1.5">Hadir</span>
                `;
                list.appendChild(card);
            });
        }

        function selectMechanic(name) {
            selectedMechanic = name;
            renderMechanics();
        }

        function renderCategoryPills() {
            const categories = ["Semua", "Oli Mesin", "Ban & Velg", "Kampas Rem", "Transmisi", "Suku Cadang", "Paket Bundling"];
            const container = document.getElementById("category-pills");
            container.innerHTML = "";
            
            categories.forEach(c => {
                const btn = document.createElement("button");
                const isActive = selectedCategory === c;
                btn.className = isActive 
                    ? "bg-[#005D3F] text-white text-xs font-bold px-4 py-2 rounded-full cursor-pointer shrink-0 transition-colors"
                    : "bg-white border border-slate-200 hover:border-slate-300 text-slate-600 text-xs font-bold px-4 py-2 rounded-full cursor-pointer shrink-0 transition-colors";
                
                btn.innerText = c;
                btn.onclick = () => {
                    selectedCategory = c;
                    renderCategoryPills();
                    renderCatalog();
                };
                container.appendChild(btn);
            });
        }

        function onSearchCatalog() {
            searchQuery = document.getElementById("catalog-search").value.toLowerCase();
            renderCatalog();
        }

        function renderCatalog() {
            const grid = document.getElementById("catalog-grid");
            grid.innerHTML = "";
            
            const filtered = products.filter(p => {
                if (selectedCategory !== "Semua") {
                    if (p.category !== selectedCategory) return false;
                }
                
                if (searchQuery) {
                    const nameMatch = p.name ? p.name.toLowerCase().includes(searchQuery) : false;
                    const skuMatch = p.sku ? p.sku.toLowerCase().includes(searchQuery) : false;
                    const barcodeMatch = p.barcode ? p.barcode.toLowerCase().includes(searchQuery) : false;
                    const aliasMatch = p.alias ? p.alias.toLowerCase().includes(searchQuery) : false;
                    const motorMatch = p.motor ? p.motor.toLowerCase().includes(searchQuery) : false;
                    
                    return nameMatch || skuMatch || barcodeMatch || aliasMatch || motorMatch;
                }
                return true;
            });
            
            if (filtered.length === 0) {
                grid.innerHTML = `
                    <div class="col-span-3 py-10 text-center text-slate-400 font-medium">
                        Produk tidak ditemukan
                    </div>
                `;
                return;
            }
            
            filtered.forEach(p => {
                const div = document.createElement("div");
                const isOutOfStock = p.stock <= 0;
                div.className = `bg-white border border-slate-100 rounded-2xl overflow-hidden relative shadow-sm hover:shadow-md transition-shadow select-none cursor-pointer`;
                if (isOutOfStock) {
                    div.className = `bg-white border border-slate-100 rounded-2xl overflow-hidden relative shadow-sm select-none cursor-not-allowed`;
                } else {
                    div.onclick = () => addToCart(p);
                }
                
                const price = getProductPriceForActiveTier(p);
                const formatRp = val => new Intl.NumberFormat('id-ID', {
                    style: 'currency', currency: 'IDR', minimumFractionDigits: 0
                }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
                
                let imgUrl = "https://images.unsplash.com/photo-1581092160607-ee22621dd758?auto=format&fit=crop&w=120&q=80";
                if (p.name.toLowerCase().includes("shell")) {
                    imgUrl = "https://images.unsplash.com/photo-1619642751034-765dfdf7c58e?auto=format&fit=crop&w=120&q=80";
                } else if (p.name.toLowerCase().includes("pad") || p.name.toLowerCase().includes("rem")) {
                    imgUrl = "https://images.unsplash.com/photo-1486006920555-c77dce18193b?auto=format&fit=crop&w=120&q=80";
                } else if (p.name.toLowerCase().includes("rantai")) {
                    imgUrl = "https://images.unsplash.com/photo-1558981806-ec527fa84c39?auto=format&fit=crop&w=120&q=80";
                } else if (p.name.toLowerCase().includes("ban")) {
                    imgUrl = "https://images.unsplash.com/photo-1578844251758-2f71da64c96f?auto=format&fit=crop&w=120&q=80";
                }
                
                div.innerHTML = `
                    <div class="relative h-28 bg-slate-50 flex items-center justify-center p-3">
                        <span class="${isOutOfStock ? 'bg-rose-600/90' : 'bg-emerald-600/90'} text-white font-extrabold text-[9px] px-2 py-0.5 rounded-br-lg absolute top-0 left-0 border-r border-b border-white">
                            Stok: ${p.stock}
                        </span>
                        <img src="${imgUrl}" alt="${p.name}" class="h-full object-contain rounded-lg">
                        ${isOutOfStock ? `
                        <div class="bg-slate-900/60 absolute inset-0 flex items-center justify-center text-white font-extrabold text-xs tracking-wider uppercase backdrop-blur-[1px]">
                            Habis
                        </div>
                        ` : ''}
                    </div>
                    <div class="p-3 text-left">
                        <h4 class="text-xs font-bold text-slate-800 leading-tight truncate">${p.name}</h4>
                        <span class="text-[9px] text-slate-400 font-bold block mt-0.5">${p.category}</span>
                        <span class="text-xs font-extrabold text-emerald-700 block mt-2">${formatRp(price)}</span>
                    </div>
                `;
                grid.appendChild(div);
            });
        }

        function addToCart(product) {
            if (product.stock <= 0) {
                showToast("Stok produk habis!");
                return;
            }
            
            const existing = cart.find(item => item.product.id === product.id);
            if (existing) {
                if (existing.qty + 1 > product.stock) {
                    showToast("Stok tidak mencukupi!");
                    return;
                }
                existing.qty++;
            } else {
                const price = getProductPriceForActiveTier(product);
                cart.push({
                    product: product,
                    price: price,
                    qty: 1,
                    discount: 0
                });
            }
            renderCart();
            showToast(`"${product.name}" masuk keranjang.`);
        }

        function renderCart() {
            const container = document.getElementById("cart-items-container");
            container.innerHTML = "";
            
            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
            
            if (cart.length === 0) {
                container.innerHTML = `
                    <div class="py-12 text-center text-slate-400 font-medium text-xs">
                        Keranjang kosong. Klik produk di katalog.
                    </div>
                `;
                updateTotals();
                return;
            }
            
            cart.forEach((item, index) => {
                let imgUrl = "https://images.unsplash.com/photo-1581092160607-ee22621dd758?auto=format&fit=crop&w=100&q=80";
                if (item.product.name.toLowerCase().includes("shell")) {
                    imgUrl = "https://images.unsplash.com/photo-1619642751034-765dfdf7c58e?auto=format&fit=crop&w=100&q=80";
                } else if (item.product.name.toLowerCase().includes("pad") || item.product.name.toLowerCase().includes("rem")) {
                    imgUrl = "https://images.unsplash.com/photo-1486006920555-c77dce18193b?auto=format&fit=crop&w=100&q=80";
                } else if (item.product.name.toLowerCase().includes("rantai")) {
                    imgUrl = "https://images.unsplash.com/photo-1558981806-ec527fa84c39?auto=format&fit=crop&w=100&q=80";
                } else if (item.product.name.toLowerCase().includes("ban")) {
                    imgUrl = "https://images.unsplash.com/photo-1578844251758-2f71da64c96f?auto=format&fit=crop&w=100&q=80";
                }
                
                const itemSubtotal = (item.price * item.qty) - item.discount;
                const div = document.createElement("div");
                div.className = "flex flex-col py-3 border-b border-slate-50 space-y-2";
                
                div.innerHTML = `
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 bg-slate-50 rounded-xl overflow-hidden border border-slate-100 flex items-center justify-center p-1.5 shrink-0">
                                <img src="${imgUrl}" alt="${item.product.name}" class="h-full object-contain rounded">
                            </div>
                            <div class="text-left">
                                <h4 class="text-xs font-bold text-slate-800 leading-tight max-w-[130px] truncate">${item.product.name}</h4>
                                <span class="text-[9px] text-slate-400 font-semibold block mt-0.5">
                                    @ ${formatRp(item.price)}
                                </span>
                            </div>
                        </div>
                        
                        <div class="flex items-center gap-2">
                            <div class="flex items-center border border-slate-200 rounded-full p-0.5 bg-white select-none shadow-sm">
                                <button onclick="changeQty(${index}, -1)" class="w-5 h-5 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100 text-[10px] font-bold">-</button>
                                <span class="w-5 text-center text-[10px] font-bold text-slate-800">${item.qty}</span>
                                <button onclick="changeQty(${index}, 1)" class="w-5 h-5 rounded-full flex items-center justify-center text-slate-500 hover:bg-slate-100 text-[10px] font-bold">+</button>
                            </div>
                            <span class="text-xs font-extrabold text-slate-800 tracking-tight shrink-0 min-w-[70px] text-right">${formatRp(itemSubtotal)}</span>
                        </div>
                    </div>
                    
                    <div class="flex items-center justify-between pl-13 text-[10px]">
                        <div class="flex items-center gap-1">
                            <span class="text-slate-400 font-semibold">Diskon (Rp):</span>
                            <input type="number" value="${item.discount}" oninput="updateItemDiscount(${index}, this.value)" min="0" max="${item.price * item.qty}"
                                class="w-20 px-2 py-0.5 bg-slate-50 border border-slate-200 rounded text-slate-800 text-[10px] font-bold focus:outline-none focus:border-emerald-600 focus:bg-white text-right">
                        </div>
                        <button onclick="removeFromCart(${index})" class="text-rose-600 hover:text-rose-800 font-semibold text-[10px]">
                            Hapus
                        </button>
                    </div>
                `;
                
                container.appendChild(div);
            });
            
            updateTotals();
        }

        function updateItemDiscount(index, val) {
            let discount = parseInt(val) || 0;
            const item = cart[index];
            const maxDiscount = item.price * item.qty;
            if (discount > maxDiscount) discount = maxDiscount;
            if (discount < 0) discount = 0;
            item.discount = discount;
            updateTotals();
        }

        function changeQty(index, amount) {
            const item = cart[index];
            if (item.qty + amount <= 0) {
                removeFromCart(index);
                return;
            }
            if (item.qty + amount > item.product.stock) {
                showToast("Stok tidak mencukupi!");
                return;
            }
            item.qty += amount;
            if (item.discount > item.price * item.qty) {
                item.discount = item.price * item.qty;
            }
            renderCart();
        }

        function removeFromCart(index) {
            const itemName = cart[index].product.name;
            cart.splice(index, 1);
            renderCart();
            showToast(`"${itemName}" dihapus dari keranjang.`);
        }

        function updateTotals() {
            let subtotal = 0;
            cart.forEach(item => {
                subtotal += (item.price * item.qty) - item.discount;
            });
            
            const globalDiscountPctInput = document.getElementById("cart-global-discount");
            let globalDiscountPct = 0;
            if (globalDiscountPctInput) {
                globalDiscountPct = parseFloat(globalDiscountPctInput.value) || 0;
                if (globalDiscountPct < 0) globalDiscountPct = 0;
                if (globalDiscountPct > 100) globalDiscountPct = 100;
            }
            
            const discountAmt = Math.round(subtotal * (globalDiscountPct / 100));
            const afterDiscount = subtotal - discountAmt;
            const taxAmt = Math.round(afterDiscount * 0.11);
            const grandTotal = afterDiscount + taxAmt;
            
            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
            
            document.getElementById("cart-subtotal").innerText = formatRp(subtotal);
            document.getElementById("cart-tax").innerText = formatRp(taxAmt);
            document.getElementById("cart-total").innerText = formatRp(grandTotal);
        }

        function setPaymentMethod(method) {
            paymentMethod = method;
            const btnTunai = document.getElementById("pay-tunai");
            const btnQris = document.getElementById("pay-qris");
            
            if (method === "Tunai") {
                btnTunai.className = "border-2 border-emerald-600 bg-emerald-50/20 rounded-2xl p-3 flex flex-col items-center justify-center select-none cursor-pointer transition-all";
                btnQris.className = "border border-slate-200 bg-white hover:border-slate-300 rounded-2xl p-3 flex flex-col items-center justify-center select-none cursor-pointer transition-all";
            } else {
                btnTunai.className = "border border-slate-200 bg-white hover:border-slate-300 rounded-2xl p-3 flex flex-col items-center justify-center select-none cursor-pointer transition-all";
                btnQris.className = "border-2 border-emerald-600 bg-emerald-50/20 rounded-2xl p-3 flex flex-col items-center justify-center select-none cursor-pointer transition-all";
            }
        }

        function processCheckout() {
            if (cart.length === 0) {
                showToast("Keranjang belanja masih kosong!");
                return;
            }
            
            const plate = document.getElementById("pos-plate-number").value.trim();
            if (!plate) {
                showToast("Harap masukkan plat nomor!");
                return;
            }
            
            const motor = document.getElementById("pos-motor-type").value;
            const invNumber = `INV-${Date.now().toString().slice(-6)}`;
            const now = new Date();
            const dateStr = now.toLocaleDateString('id-ID', { day: 'numeric', month: 'short', year: 'numeric' }) + " " + now.toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit' }) + " WIB";
            
            document.getElementById("rec-invoice").innerText = invNumber;
            document.getElementById("rec-date").innerText = dateStr;
            document.getElementById("rec-customer").innerText = selectedCustomer ? `${selectedCustomer.name} (${selectedCustomer.tier === 4 ? 'Dealer' : (selectedCustomer.tier === 3 ? 'Agen' : (selectedCustomer.tier === 2 ? 'Grosir' : 'Eceran'))})` : "Umum";
            document.getElementById("rec-plate").innerText = plate;
            document.getElementById("rec-motor").innerText = motor;
            document.getElementById("rec-mechanic").innerText = selectedMechanic || "Agus Supriatno";
            
            const itemsList = document.getElementById("rec-items-list");
            itemsList.innerHTML = "";
            
            let subtotal = 0;
            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
            
            cart.forEach(item => {
                const itemSub = (item.price * item.qty) - item.discount;
                subtotal += itemSub;
                
                const row = document.createElement("div");
                row.className = "space-y-0.5";
                row.innerHTML = `
                    <div class="flex justify-between font-bold text-slate-800">
                        <span>${item.product.name}</span>
                        <span>${formatRp(itemSub)}</span>
                    </div>
                    <div class="flex justify-between text-[9px] text-slate-500">
                        <span>${item.qty} Pcs x ${formatRp(item.price)}</span>
                        ${item.discount > 0 ? `<span>Disc: -${formatRp(item.discount)}</span>` : ''}
                    </div>
                `;
                itemsList.appendChild(row);
            });
            
            const globalDiscountPct = parseFloat(document.getElementById("cart-global-discount").value) || 0;
            const discountAmt = Math.round(subtotal * (globalDiscountPct / 100));
            const afterDiscount = subtotal - discountAmt;
            const taxAmt = Math.round(afterDiscount * 0.11);
            const grandTotal = afterDiscount + taxAmt;
            
            document.getElementById("rec-subtotal").innerText = formatRp(subtotal);
            document.getElementById("rec-discount-label").innerText = `Diskon (${globalDiscountPct}%):`;
            document.getElementById("rec-discount").innerText = `-${formatRp(discountAmt)}`;
            document.getElementById("rec-tax").innerText = formatRp(taxAmt);
            document.getElementById("rec-total").innerText = formatRp(grandTotal);
            
            document.getElementById("rec-payment-method").innerText = paymentMethod;
            
            const cashRow = document.getElementById("rec-cash-paid-row");
            const changeRow = document.getElementById("rec-change-row");
            
            if (paymentMethod === "Tunai") {
                cashRow.classList.remove("hidden");
                changeRow.classList.remove("hidden");
                document.getElementById("receipt-cash-paid").value = grandTotal;
                document.getElementById("receipt-change").innerText = "Rp0";
            } else {
                cashRow.classList.add("hidden");
                changeRow.classList.add("hidden");
            }
            
            document.getElementById("receipt-modal").classList.remove("hidden");
        }

        function calculateReceiptChange() {
            const totalStr = document.getElementById("rec-total").innerText.replace(/[^0-9]/g, '');
            const total = parseInt(totalStr) || 0;
            const paid = parseInt(document.getElementById("receipt-cash-paid").value) || 0;
            
            const change = paid - total;
            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');
            
            document.getElementById("receipt-change").innerText = change >= 0 ? formatRp(change) : "-";
        }

        function closeReceiptModal() {
            document.getElementById("receipt-modal").classList.add("hidden");
        }

        function submitReceiptCheckout() {
            const formatRp = val => new Intl.NumberFormat('id-ID', {
                style: 'currency', currency: 'IDR', minimumFractionDigits: 0
            }).format(val).replace(/,00$/, '').replace('IDR', 'Rp');

            let paid = 0;
            const totalStr = document.getElementById("rec-total").innerText.replace(/[^0-9]/g, '');
            const grandTotal = parseInt(totalStr) || 0;

            if (paymentMethod === "Tunai") {
                paid = parseInt(document.getElementById("receipt-cash-paid").value) || 0;
                if (paid < grandTotal) {
                    showToast("Uang yang dibayarkan kurang!");
                    return;
                }
            } else {
                paid = grandTotal;
            }

            // FIFO stock deduction
            let batches = JSON.parse(localStorage.getItem("bengkel_batches") || "[]");
            if (batches.length === 0) {
                batches = [
                    { id: "BCH-SHELL-A-20260520", productId: "shell", entity: "Andi", qty: 14, remaining: 14, buyPrice: 120000, date: "2026-05-20", supplier: "PT Astra Otoparts", rak: "Rak A-1" },
                    { id: "BCH-SHELL-B-20260522", productId: "shell", entity: "Budi", qty: 10, remaining: 10, buyPrice: 125000, date: "2026-05-22", supplier: "Sinar Jaya Motor", rak: "Rak A-1" },
                    
                    { id: "BCH-PAD-A-20260518", productId: "pad", entity: "Andi", qty: 8, remaining: 8, buyPrice: 35000, date: "2026-05-18", supplier: "PT Astra Otoparts", rak: "Rak A-2" },
                    { id: "BCH-PAD-C-20260521", productId: "pad", entity: "Ceci", qty: 4, remaining: 4, buyPrice: 38000, date: "2026-05-21", supplier: "PT Astra Otoparts", rak: "Rak A-2" },
                    
                    { id: "BCH-RANTAI-B-20260515", productId: "rantai", entity: "Budi", qty: 2, remaining: 2, buyPrice: 200000, date: "2026-05-15", supplier: "Yamaha Genuine Parts", rak: "Rak C-1" },
                    { id: "BCH-PIRELLI-C-20260510", productId: "pirelli", entity: "Ceci", qty: 8, remaining: 8, buyPrice: 260000, date: "2026-05-10", supplier: "Sinar Jaya Motor", rak: "Rak B-1" },
                    { id: "BCH-FILTER-A-20260505", productId: "filter", entity: "Andi", qty: 15, remaining: 15, buyPrice: 28000, date: "2026-05-05", supplier: "PT Astra Otoparts", rak: "Rak A-2" }
                ];
            }

            const itemSalesLogs = [];
            let subtotal = 0;

            cart.forEach(item => {
                const prod = products.find(p => p.id === item.product.id);
                if (prod) {
                    prod.stock = Math.max(0, prod.stock - item.qty);
                }

                let qtyNeeded = item.qty;
                const itemSub = (item.price * item.qty) - item.discount;
                subtotal += itemSub;

                const productBatches = batches
                    .filter(b => b.productId === item.product.id && b.remaining > 0)
                    .sort((a, b) => new Date(a.date) - new Date(b.date));

                productBatches.forEach(batch => {
                    if (qtyNeeded <= 0) return;
                    const deducted = Math.min(qtyNeeded, batch.remaining);
                    batch.remaining -= deducted;
                    
                    const ratio = deducted / item.qty;
                    const itemRev = ratio * (item.price * item.qty - item.discount);

                    itemSalesLogs.push({
                        batchId: batch.id,
                        productId: item.product.id,
                        productName: item.product.name,
                        category: item.product.category,
                        entity: batch.entity,
                        qty: deducted,
                        buyPrice: batch.buyPrice,
                        salePrice: item.price,
                        discount: item.discount * ratio,
                        revenue: itemRev
                    });

                    qtyNeeded -= deducted;
                });

                if (qtyNeeded > 0) {
                    itemSalesLogs.push({
                        batchId: "BCH-FALLBACK",
                        productId: item.product.id,
                        productName: item.product.name,
                        category: item.product.category,
                        entity: "Andi",
                        qty: qtyNeeded,
                        buyPrice: item.product.buyPrice || 0,
                        salePrice: item.price,
                        discount: item.discount * (qtyNeeded / item.qty),
                        revenue: qtyNeeded * (item.price - (item.discount / item.qty))
                    });
                }
            });

            localStorage.setItem("bengkel_products", JSON.stringify(products));
            localStorage.setItem("bengkel_batches", JSON.stringify(batches));

            const invNum = document.getElementById("rec-invoice").innerText;
            const globalDiscountPct = parseFloat(document.getElementById("cart-global-discount").value) || 0;
            const discountAmt = Math.round(subtotal * (globalDiscountPct / 100));
            const afterDiscount = subtotal - discountAmt;
            const taxAmt = Math.round(afterDiscount * 0.11);

            const cashierUser = JSON.parse(localStorage.getItem("bengkel_current_user") || '{"username": "kasir_bengkel"}');
            const plate = document.getElementById("pos-plate-number").value.trim();
            const motor = document.getElementById("pos-motor-type").value;

            const saleRecord = {
                invoice: invNum,
                date: new Date().toISOString().split('T')[0],
                timestamp: new Date().toLocaleString('id-ID'),
                customer: selectedCustomer ? selectedCustomer.name : "Umum",
                plateNumber: plate,
                motorType: motor,
                mechanic: selectedMechanic || "Agus Supriatno",
                items: cart.map(c => ({
                    id: c.product.id,
                    name: c.product.name,
                    qty: c.qty,
                    price: c.price,
                    discount: c.discount
                })),
                splits: itemSalesLogs,
                subtotal: subtotal,
                discountAmt: discountAmt,
                taxAmt: taxAmt,
                grandTotal: grandTotal,
                cashPaid: paid,
                changeAmt: paid - grandTotal,
                paymentMethod: paymentMethod,
                cashier: cashierUser.username
            };

            const sales = JSON.parse(localStorage.getItem("bengkel_sales") || "[]");
            sales.unshift(saleRecord);
            localStorage.setItem("bengkel_sales", JSON.stringify(sales));

            if (selectedCustomer) {
                const now = new Date();
                const dateStr = now.toLocaleDateString('id-ID', { day: '2-digit', month: '2-digit', year: 'numeric' });
                const itemsSummary = cart.map(item => `${item.qty} Pcs ${item.product.name}`).join(", ");
                
                const customerObj = customers.find(c => c.id === selectedCustomer.id);
                if (customerObj) {
                    if (!customerObj.history) customerObj.history = [];
                    customerObj.history.unshift({
                        date: dateStr,
                        invoice: invNum,
                        total: grandTotal,
                        items: itemsSummary
                    });
                    localStorage.setItem("bengkel_customers", JSON.stringify(customers));
                }
            }

            // Audit Log
            const auditLogs = JSON.parse(localStorage.getItem("bengkel_audit_logs") || "[]");
            auditLogs.unshift({
                timestamp: new Date().toLocaleString('id-ID'),
                user: cashierUser.username,
                action: "Transaksi POS",
                details: `Berhasil memproses invoice ${invNum} - Total: ${formatRp(grandTotal)}`
            });
            localStorage.setItem("bengkel_audit_logs", JSON.stringify(auditLogs));

            showToast("Transaksi Berhasil Diproses!");
            cart = [];
            renderCart();
            renderCatalog();
            closeReceiptModal();
        }

        function triggerVoid() {
            if (cart.length === 0) {
                showToast("Tidak ada transaksi berjalan untuk di-void!");
                return;
            }
            document.getElementById("void-pin").value = "";
            document.getElementById("void-reason").value = "";
            document.getElementById("void-modal").classList.remove("hidden");
        }

        function closeVoidModal() {
            document.getElementById("void-modal").classList.add("hidden");
        }

        function submitVoidTransaction() {
            const pin = document.getElementById("void-pin").value;
            const reason = document.getElementById("void-reason").value.trim();
            
            if (pin !== "1234") {
                showToast("PIN Otorisasi Salah!");
                return;
            }
            if (!reason) {
                showToast("Harap isi alasan void!");
                return;
            }

            const cashierUser = JSON.parse(localStorage.getItem("bengkel_current_user") || '{"username": "kasir_bengkel"}');
            const subtotal = cart.reduce((acc, c) => acc + (c.price * c.qty - c.discount), 0);
            const globalDiscountPct = parseFloat(document.getElementById("cart-global-discount").value) || 0;
            const discountAmt = Math.round(subtotal * (globalDiscountPct / 100));
            const afterDiscount = subtotal - discountAmt;
            const taxAmt = Math.round(afterDiscount * 0.11);
            const grandTotal = afterDiscount + taxAmt;

            const voidRecord = {
                invoice: `INV-VOID-${Date.now().toString().slice(-6)}`,
                timestamp: new Date().toLocaleString('id-ID'),
                cashier: cashierUser.username,
                reason: reason,
                amount: grandTotal,
                items: cart.map(c => `${c.qty} Pcs ${c.product.name}`).join(", ")
            };

            const voids = JSON.parse(localStorage.getItem("bengkel_voids") || "[]");
            voids.unshift(voidRecord);
            localStorage.setItem("bengkel_voids", JSON.stringify(voids));

            // Audit Log
            const auditLogs = JSON.parse(localStorage.getItem("bengkel_audit_logs") || "[]");
            auditLogs.unshift({
                timestamp: new Date().toLocaleString('id-ID'),
                user: cashierUser.username,
                action: "Void Transaksi",
                details: `Membatalkan keranjang POS senilai ${new Intl.NumberFormat('id-ID', { style: 'currency', currency: 'IDR', minimumFractionDigits: 0 }).format(grandTotal).replace(/,00$/, '').replace('IDR', 'Rp')} - Alasan: ${reason}`
            });
            localStorage.setItem("bengkel_audit_logs", JSON.stringify(auditLogs));

            cart = [];
            renderCart();
            showToast("Transaksi Berhasil Dibatalkan (Void)!");
            closeVoidModal();
        }

        function clearCart() {
            cart = [];
            renderCart();
            showToast("Keranjang dibersihkan.");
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
