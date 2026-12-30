<?php

// Riwayat perubahan untuk layar Pengaturan > Riwayat Update. Terbaru di atas; tambah entri baru saat rilis.
return [
    [
        'version' => 'v2026.12.56',
        'date' => '2026-12-30',
        'items' => [
            'Penerimaan Barang (K227): pada bon PPN Include yang berisi beberapa barang, harga modal tiap barang sekarang dipisah PPN-nya sesuai harganya masing-masing. Sebelumnya barang terakhir tercatat terlalu murah dan barang lain terlalu mahal. Total bon, utang, dan PPN tidak berubah. Bon lama tidak diubah.',
            'Dashboard Gudang > Koreksi (K227): koreksi pada bon PPN Include sekarang ikut memisahkan PPN, sehingga modal dan total bonnya sama dengan bon baru dan Ubah Bon.',
            'Dashboard Gudang > Koreksi (K228): barang yang sama di satu bon sekarang bisa dikoreksi berkali-kali. Sebelumnya koreksi kedua yang mengubah nilai ditolak.',
            'Dashboard Gudang > Koreksi (K228): menekan Simpan dua kali tidak lagi mencatat koreksi jumlah dua kali. Jika barisnya sudah berubah sejak popup dibuka, muncul pesan untuk membuka ulang popup.',
        ],
    ],
    [
        'version' => 'v2026.12.55',
        'date' => '2026-12-30',
        'items' => [
            'Penerimaan Barang > Retur (K226): produk yang sama di dua baris satu bon sekarang mengambil stok dan harga dari barisnya masing-masing. Harga beli tampil di bawah nama supaya kedua baris bisa dibedakan. Retur ditolak jika jumlahnya melebihi sisa.',
            'Penerimaan Barang (K226): Sisa Utang bon sekarang ikut berubah setelah harga atau jumlah dikoreksi lewat Koreksi di Dashboard Gudang, termasuk untuk bon yang sudah dikoreksi sebelumnya.',
            'Dashboard Gudang > Koreksi (K226): koreksi ditolak jika total bon menjadi lebih kecil dari yang sudah dibayar atau diretur, sama seperti Ubah Bon. Alasan penolakannya tampil di atas popup sampai ditutup. Menyimpan tanpa mengubah harga, diskon, atau jumlah tidak lagi menggeser nilai bon.',
            'Dashboard Gudang dan Data Master (K226): tombol Riwayat dan foto rak sekarang bisa dibuka untuk nama yang memakai tanda petik, misalnya ring 17".',
            'Dashboard Gudang > Koreksi (K226): barang yang dibeli per dus, box, atau set sekarang dihitung benar saat harga atau jumlahnya dikoreksi. Sebelumnya total bon dan utangnya bisa berlipat. Selisih jumlah diisi dalam satuan stok, misalnya Pcs, dan satuannya sekarang tampil di popup.',
            'Kalender Absensi (K226): saat dibuka pada tanggal 29 sampai 31, tombol panah tidak lagi melewati bulan yang lebih pendek, misalnya Februari, dan tanda kasbon serta tanggal gajian tampil di bulan yang benar. Panah bulan berikutnya di Pegawai & Payroll sekarang terlihat.',
        ],
    ],
    [
        'version' => 'v2026.12.54',
        'date' => '2026-12-28',
        'items' => [
            'Kartu Stok (K225): keterangan retur ke supplier sekarang memuat alasan returnya, termasuk retur lama yang alasannya sudah diisi. Berlaku juga di Detail Mutasi Stok dan riwayat produk di Dashboard Gudang.',
            'Penerimaan Barang > Detail Bon (K225): ada bagian Riwayat Retur jika barang di bon itu pernah diretur, berisi tanggal, barang, jumlah, nilai, alasan, dan pengguna.',
            'Barang Rusak (Retur) (K225): tab baru "Retur dari Bon" menampilkan barang yang diretur lewat tombol Retur di Penerimaan Barang. Tab ini hanya untuk dilihat; daftar dan total barang rusak dari void bon penjualan tidak berubah.',
            'Penerimaan Barang > Retur (K225): barang Non-Inventaris sekarang bisa diretur, sendiri atau bersama barang stok. Kolom Tersedia untuk barang itu sudah dikurangi retur sebelumnya.',
            'Laporan Stok dan Kartu Stok (K225): tanda petik, &, < dan > di nama barang dan keterangan tidak hilang lagi, misalnya ring 17".',
            'Barang Rusak (Retur) (K225): daftar tidak lagi tampil kosong saat filter diganti dari halaman 2 dan seterusnya, padahal datanya ada.',
        ],
    ],
    [
        'version' => 'v2026.12.53',
        'date' => '2026-12-27',
        'items' => [
            'Harga Modal Faktur (K224): tanda "-" sekarang bisa diklik untuk membuka riwayat faktur produk itu, termasuk faktur yang stoknya sudah habis. Berlaku di Data Master, Kasir, dan Dashboard Gudang saat Harga Modal sedang dibuka. Angka Harga Modal Faktur tidak berubah.',
        ],
    ],
    [
        'version' => 'v2026.12.52',
        'date' => '2026-12-27',
        'items' => [
            'Kasir (K221): total bon tidak bisa lagi minus karena Diskon Global. Jika barang dihapus, jumlah dikurangi, atau harga diturunkan sampai subtotal di bawah diskon Rp, diskonnya ikut turun menjadi sebesar subtotal.',
            'Kasir (K221): kolom Diskon Global dilebarkan supaya angka jutaan terbaca utuh. Mengganti pilihan % atau Rp mengembalikan diskon ke 0, jadi angkanya perlu diketik ulang.',
            'Kasir (K221): tab order baru tidak lagi memakai nama yang sama dengan tab yang masih terbuka.',
            'Impor Data Master (K222): pratinjau dan penerapan file besar memakai memori server lebih sedikit. Isi dan hasil impor tidak berubah.',
            'Ubah produk (K223): Stok Minimum 0 sekarang tampil dan tersimpan sebagai 0. Sebelumnya form menampilkan 2 dan angka itu ikut tersimpan. Produk yang terlanjur menjadi 2 perlu diubah sendiri.',
        ],
    ],
    [
        'version' => 'v2026.12.51',
        'date' => '2026-12-26',
        'items' => [
            'Hak Akses (K214): saklar baru "Lihat Harga Modal & Modal Faktur (buka-tutup sandi)". Jika dimatikan untuk kasir atau gudang, Harga Modal tidak tampil dan tidak bisa dibuka. Bawaannya menyala, jadi tidak ada yang berubah sebelum diatur.',
            'Dashboard Gudang > Detail Produk (K214): gambar produk bisa diklik untuk diperbesar, dan Harga Modal, Harga Modal Faktur, HET, Harga Jual, serta Harga Bengkel sekarang tampil.',
            'Kasir > Detail Produk (K214): gambar produk bisa diklik untuk diperbesar.',
            'Kasir > Detail Produk (K216): membuka atau menutup Harga Modal tidak lagi mengubah angka stok, rincian gudang, dan pilihan satuan produk itu. Sebelumnya stok gudang lain ikut terhitung sampai katalog dimuat ulang.',
            'Impor Data Master (K215): untuk mengubah sebagian data, misalnya HET saja, cukup isi KODE ITEM dan kolom yang diubah. Sel kosong atau kolom yang tidak ada tidak mengubah data produk lama; angka 0 yang diketik tetap ditulis 0.',
            'Template Data Master (K215): ada kolom baru SPESIFIKASI, ikut terisi di Ekspor untuk Saldo Awal dan bisa diimpor.',
            'Template Data Master (K216): judul kolom diberi warna dan catatan. KODE ITEM wajib diisi, STOK AWAL dikosongkan jika hanya mengubah informasi barang, kolom lain boleh kosong. Penjelasan tiap kolom ada di sheet Petunjuk.',
            'Ekspor untuk Saldo Awal (K217): Harga Jual, Bengkel, Langganan, dan Dealer di file sekarang sama dengan harga yang dipakai kasir. Sebelumnya harga yang diubah lewat Ubah produk bisa keluar sebagai harga lama, lalu ikut terbawa saat file itu diimpor lagi. Harga di kasir tidak berubah.',
            'Impor Data Master (K218): mengimpor ulang file ekspor tidak lagi membuat varian ganda pada produk yang Judul Item-nya kosong, dan tidak mengubah harga kasir. Angka "Varian Baru" di pratinjau sekarang sama dengan varian yang benar-benar dibuat. File yang diekspor sebelum pembaruan ini sebaiknya diekspor ulang.',
            'Kasir (K219): Diskon Global sekarang milik tab order masing-masing. Bon baru selalu mulai dari 0 dan %, dan diskon bon lain atau bon yang sudah di-pending tidak lagi terbawa.',
            'Dashboard Gudang > Detail Produk (K220): Stok Minimum menampilkan angka produk itu. Sebelumnya selalu tertulis 10.',
            'Laporan Stok (K220): file ekspor tidak lagi memuat kolom Harga Modal yang kosong jika hak lihat harga modal dimatikan.',
        ],
    ],
    [
        'version' => 'v2026.12.50',
        'date' => '2026-12-23',
        'items' => [
            'Barcode dan kode item (K213): kode milik produk atau paket bundling yang sudah dihapus sekarang bisa dipakai lagi, termasuk yang dihapus sebelum pembaruan ini. Kode milik produk yang masih aktif tetap ditolak.',
            'Ubah produk (K213): mengosongkan semua barcode sambil mengganti gambar sekarang tersimpan.',
        ],
    ],
    [
        'version' => 'v2026.12.49',
        'date' => '2026-12-23',
        'items' => [
            'Duplikasi item (K212): gambar, foto rak, dan link item asal tidak lagi ikut tersalin. Barcode asal ikut terisi, tetapi wajib diganti sebelum bisa disimpan. Berlaku di Data Master dan layar kasir.',
            'Ubah produk (K212): gambar produk saat ini sekarang tampil di form, dan ada pilihan "Hapus gambar produk".',
        ],
    ],
    [
        'version' => 'v2026.12.48',
        'date' => '2026-12-22',
        'items' => [
            'Laporan Pembelian (K206): menu baru dengan tab Detail, Harian, Rekap per Entitas, dan Rekap per Supplier. Bisa disaring per periode, nomor transaksi, supplier, gudang, entitas, dan hanya yang kena pajak, lalu diekspor ke Excel atau PDF.',
            'Stok keluar (K210): penjualan, item keluar, dan pindah gudang sekarang memotong dulu stok faktur dengan Harga Modal Faktur yang aktif (tertinggi), lalu tertinggi berikutnya. Aturan Saldo Awal tidak berubah dan bon lama tidak ikut berubah.',
            'PPN di bon (K211): untuk toko Non-PKP, bon Include menampilkan "Include" di riwayat dan tulisan "Harga sudah termasuk PPN" di preview, nota cetak, dan PDF. Layar Ubah Bon tidak lagi menampilkan nominal PPN yang tidak tersimpan.',
        ],
    ],
    [
        'version' => 'v2026.12.47',
        'date' => '2026-12-22',
        'items' => [
            'Harga Modal Faktur (K208): sekarang tampil juga di Data Master dan layar kasir, ikut buka-tutup password Harga Modal. Klik angkanya untuk melihat riwayat faktur dan cara hitungnya.',
            'Harga Modal Faktur (K208): angka yang tampil kini harga modal tertinggi di antara faktur yang stoknya masih ada.',
            'Excel Data Master (K209): ada kolom baru PANTAU STOK (Ya/Tidak) di ekspor dan template, dan bisa diubah lewat impor. File lama tanpa kolom ini tetap bisa diimpor dan pengaturan produk tidak berubah.',
        ],
    ],
    [
        'version' => 'v2026.12.46',
        'date' => '2026-12-22',
        'items' => [
            'Form produk (K207): produk dengan harga jual jauh di atas HET (lebih dari 1000%) sekarang bisa disimpan. Kolom bantu persen terhadap HET tidak lagi menghalangi tombol Simpan, termasuk di tingkat harga yang tersembunyi.',
        ],
    ],
    [
        'version' => 'v2026.12.45',
        'date' => '2026-12-21',
        'items' => [
            'Harga Modal Faktur (K204): di kartu produk (Dashboard Gudang > Cari Barang) muncul harga modal per pcs yang dihitung hanya dari faktur pembelian (stok Saldo Awal tidak ikut). Angkanya ikut buka-tutup password Harga Modal; klik angkanya untuk melihat riwayat faktur dan cara hitungnya.',
            'Penerimaan Barang (K204): kolom baru Modal / pcs (otomatis) di sebelah Total, kolom Modal Produk / pcs di Detail Bon, dan pencarian bon masuk kini juga mencari nama produk dan barcode di dalam faktur.',
            'Laporan Mutasi Stok (K205): laporan Item Masuk, Item Keluar, Transfer Item, dan Stock Opname dengan filter periode, nomor transaksi, gudang, jenis, dan merek, plus ekspor Excel.',
            'Ubah bon pengerjaan/pending (K203): nama pelanggan, nama motor, dan plat yang diganti kasir sekarang benar-benar tersimpan dan tampil di riwayat.',
            'Nota (K203): preview, cetak, dan PDF menampilkan baris PPN sendiri dengan keterangan Include/Exclude; pilihan PPN di kasir tidak lagi kembali ke Tanpa Pajak setelah halaman dimuat ulang.',
            'Rekap Penjualan (K203): bisa disaring per akun kasir dan dikelompokkan per tanggal, minggu, bulan, atau tahun.',
        ],
    ],
    [
        'version' => 'v2026.12.44',
        'date' => '2026-12-19',
        'items' => [
            'Dashboard Gudang > Perpindahan Stok (K202): tombol Stock Opname dihapus. Stock Opname sekarang hanya lewat menu Stock Opname di samping.',
        ],
    ],
    [
        'version' => 'v2026.12.43',
        'date' => '2026-12-19',
        'items' => [
            'Stock Opname (K200): barcode tiap produk kini tampil di daftar opname, detail riwayat, dan pratinjau impor Excel (semua barcode, tidak terpotong).',
            'Ekspor untuk Saldo Awal (K201): kolom harga (Modal, HET, Jual, Bengkel, Langganan, Dealer) berformat ribuan seperti Laporan Stok; Kode Item dan Barcode tetap teks agar angka 0 di depan tidak hilang. Isi file dan impor ulang tidak berubah.',
        ],
    ],
    [
        'version' => 'v2026.12.42',
        'date' => '2026-12-19',
        'items' => [
            'Dashboard Gudang (K192): modal Detail Produk kini turut menampilkan kolom Kata Kunci di bawah Spesifikasi dan Persamaan.',
        ],
    ],
    [
        'version' => 'v2026.12.41',
        'date' => '2026-12-19',
        'items' => [
            'Master Data (K178): rumus persen harga Umum, Bengkel, Tier 3, dan Tier 4 diubah menjadi % di atas HET (positif markup), sementara Harga Modal tetap % diskon HET.',
            'Master Data (K179-K180): form produk memisahkan input Persamaan dan Kata Kunci, serta kolom Keterangan pada tabel hanya menampilkan Spesifikasi (tidak lagi menyalin Persamaan saat spesifikasi kosong).',
            'Bon Penjualan & Kasir (K181): catatan retur pada riwayat penjualan kasir tidak lagi terpotong dan seluruh pratinjau/cetak/PDF bon kini menyertakan tanggal sekaligus alasan retur.',
            'Katalog POS (K182): kartu dan tampilan daftar katalog POS kini ikut menampilkan informasi Spesifikasi dan Persamaan.',
            'Kalender Absensi (K183): perbaikan pergeseran kolom hari pada Kalender Absensi Pegawai (Admin & Pegawai) agar tanggal cocok dengan header hari MIN-SAB.',
            'Dashboard Gudang (K184): tombol Reset kini ikut mengosongkan ketiga filter dropdown (Rak, Jenis, Merek) beserta penyimpanannya.',
            'Detail Paket Bundling (K185): kolom Rak pada tabel Komponen Penyusun di POS & Gudang kini menampilkan rak seluruh 3 gudang secara bertumpuk vertikal.',
            'Keamanan Harga Modal (K186-K188): Harga Modal untuk role Gudang & Kasir kini disembunyikan default dengan ikon mata dan hanya terbuka setelah verifikasi password akun Admin; hak ubah Harga Modal dibatasi khusus Admin.',
            'Pengaturan PPN POS (K189): admin dapat menetapkan indikator PPN bawaan bon kasir (Non PPN, Include PPN, atau Exclude PPN) di Pengaturan > Pajak.',
            'Referensi Lookup & Filter Kelengkapan Produk (K190-K191): penghapusan Kategori, Merk, dan Satuan (satuan maupun Hapus semua) diblokir/dilewati jika masih dipakai produk walau stok 0; Data Master & Gudang menambahkan filter produk yang belum memiliki Kategori atau Merk.',
        ],
    ],
    [
        'version' => 'v2026.12.40',
        'date' => '2026-12-18',
        'items' => [
            'Perbaikan POS (K177): popup preview Foto Rak dari modal Detail Produk kini tampil di atas modal Detail Produk (z-index 10000 via swal-pos-top) sehingga tidak lagi tertutup di belakangnya.',
        ],
    ],
    [
        'version' => 'v2026.12.39',
        'date' => '2026-12-17',
        'items' => [
            'Kartu Stok (K170): menampilkan kolom akun pengguna yang melakukan transaksi serta tombol aksi Detail, Ubah, dan Hapus (dengan perlindungan hak akses dan konfirmasi), serta kolom Pengguna di modal Kartu Stok POS.',
            'Gudang mode Daftar (K171): menambahkan kolom Merk (termasuk saat menyalin baris terpilih ke TSV).',
            'Master Data & Tampilan Produk (K172): merk kini mendukung ikon gambar opsional (unggah WebP, tautan URL, atau hapus ikon seperti Rak), label Merk dan Jenis tampil hitam tebal lebih jelas di kartu/daftar produk, sementara pencarian dan filter tetap berbasis teks.',
            'Paket Bundling (K173): Daftar Paket Aktif kini dapat diurutkan berdasarkan nama (A-Z / Z-A) dan kolom komponen ditampilkan sebagai daftar vertikal (- 1x ...).',
            'Bon Kasir (K174): menambahkan kolom Rak dan HET khusus pada pratinjau/tampilan bon di layar kasir POS (tidak mengubah cetak thermal, PDF pelanggan, maupun pratinjau gudang).',
            'Transaksi POS (K175): kolom No. Telepon kini berdiri sendiri dan tidak ikut terhapus atau tertimpa saat memilih atau mengganti nama pelanggan.',
            'Detail Produk POS (K176): menambahkan informasi Spesifikasi dan Persamaan pada modal Detail Produk di halaman kasir.',
        ],
    ],
    [
        'version' => 'v2026.12.38',
        'date' => '2026-12-17',
        'items' => [
            'Performa & Komisi Pegawai (K165): filter rentang tanggal Dari/Sampai mandiri di tab Performa & Komisi Pegawai dengan normalisasi tanggal terbalik dan validasi tanggal.',
            'Laporan Mutasi per Entitas (K166): tampilan maks 25/50/100 baris per halaman per entitas dan Export Excel (.xlsx) streaming dengan format teks SKU, pemisah ribuan rupiah, lebar kolom otomatis, serta rincian Modal Awal.',
            'Daftar Bon Masuk (K167): klik header kolom untuk mengurutkan (termasuk PPN), urutan bawaan dari No Transaksi, dan penyempurnaan filter 1 supplier dengan badge aktif.',
            'Master Data (K168): rumus kolom persen harga di bawah Harga Modal dan matriks harga diubah menjadi % diskon dari HET (mis. HET 100.000 dan modal 80.000 tampil 20%).',
            'Gudang (K169): kartu produk, mode daftar, dan modal Detail Produk kini menampilkan Spesifikasi dan Persamaan serta shortcut Ubah Item ke Master Data.',
        ],
    ],
    [
        'version' => 'v2026.12.37',
        'date' => '2026-12-16',
        'items' => [
            'Saldo Kas Awal (K161): halaman khusus Super Admin untuk mengisi saldo kas awal per entitas agar setoran/pembelian tidak minus; mendukung batal dengan jurnal pembalik.',
            'Riwayat Retur & Penjualan (K162): tombol Riwayat Retur & filter di POS, hapus retur via hak akses khusus (otomatis membalik stok, jurnal, dan jumlah retur bila stok belum terpakai), serta keterangan Diretur pada daftar/detail dan struk bon penjualan.',
            'Payroll & Absensi (K163): siklus gaji menghitung hari masuk dan komisi secara bergulir sejak gaji terakhir per pegawai sehingga absensi setelah gajian di bulan yang sama tetap bisa disimpan; dilengkapi tanggal cut-off gaji dan cetak ulang slip.',
            'Laporan Stok (K164): tombol Export Excel (.xlsx) langsung dengan format teks pada barcode/kode barang, format angka pada stok/nominal, lebar kolom otomatis, mengikuti filter aktif dan hak akses HPP.',
        ],
    ],
    [
        'version' => 'v2026.12.36',
        'date' => '2026-12-15',
        'items' => [
            'Gudang: Detail paket bundling kini menampilkan Tersedia per gudang dan tabel Komponen Penyusun (barcode, nama, merk, rak, stok, HET, harga jual, qty/paket) seperti di kasir.',
            'Penerimaan Barang & piutang: bon yang sisanya tinggal pecahan di bawah Rp 1 kini dianggap lunas (tombol Bayar hilang); bayar yang dibulatkan ke bawah langsung melunasi.',
            'Laporan Stok: filter Rak, Jenis, Merek dan urutan naik/turun seperti di Gudang; Export CSV ikut filter.',
            'Supplier: isian PPN Bawaan (Non/Include/Exclude); di Penerimaan Bon PPN otomatis terpilih saat supplier dipilih, tetap bisa diganti.',
            'Penerimaan Bon: dialog Item Baru kini punya isian HET dan Harga Modal (Harga Modal hanya untuk yang berhak ubah HPP).',
            'Gudang: baris barang di Item Masuk, Item Keluar dan Pindah Gudang kini menampilkan barcode di bawah nama.',
        ],
    ],
    [
        'version' => 'v2026.12.35',
        'date' => '2026-12-15',
        'items' => [
            'Perbaikan: simpan produk sambil mengunggah gambar produk / foto rak tidak lagi gagal "Kolom owner split harus true atau false".',
            'Kasir: Detail Produk kini menampilkan foto rak di samping lokasi rak.',
            'Paket Bundling: Daftar Paket Aktif dipindah ke bawah formulir dengan lebar penuh agar kolom komponen terbaca.',
        ],
    ],
    [
        'version' => 'v2026.12.34',
        'date' => '2026-12-14',
        'items' => [
            'Perbaikan: cari barang dengan kata kunci sambil diurutkan (Jenis/Merk/HET) tidak lagi "Gagal memuat: HTTP 500".',
            'Kasir dan Gudang: filter Rak, Jenis, Merek, dan Urut berdasar (Kode Item, Nama Item, Jenis, Merek, Keterangan, Supplier, Harga HET) dengan tombol Naik/Turun; semua pilihan bisa diketik.',
            'Total Nilai Stok (beranda Gudang dan Laporan Stok) hanya terlihat oleh admin; gudang dan kasir melihat kartu "Stok Kosong".',
            'Pengaturan > Pajak: pilihan "Omzet Barang Non-Inventaris" dibagi rata ke 3 pemilik untuk semua barang Non-Inventaris (berlaku untuk penjualan setelah disimpan).',
            'Pelanggan tidak dobel lagi: nama umum (UMUM/Umum/-) tidak dibuat jadi pelanggan, dan nama yang sama dipakai ulang. Bon Pending/DP/Hutang wajib nama pelanggan asli.',
        ],
    ],
    [
        'version' => 'v2026.12.33',
        'date' => '2026-12-14',
        'items' => [
            'Barang Non-Inventaris kini bisa diatur "Bagi rata 3 pemilik (seperti jasa)" di Data Master: omzetnya dibagi sama besar ke MISYANTO, BILIAM, dan DANIEL di Setoran dan pembukuan antar-entitas; retur/void ikut membalik pembagiannya.',
            'Perbaikan internal: pemeriksaan otomatis memori backup dibuat stabil agar rilis tidak tertahan.',
        ],
    ],
    [
        'version' => 'v2026.12.32',
        'date' => '2026-12-14',
        'items' => [
            'Setoran Tutup Toko: angka Modal, Omzet Barang, Jasa, dan Total per penerima kini bisa diklik untuk melihat sumbernya (nota, barang, jenis, qty, dan alasan masuk ke penerima itu).',
            'Export CSV (Laporan Stok, Mutasi per Entitas) kini terbuka rapi per kolom di Excel: pemisah titik koma, angka polos, dan barcode panjang tidak berubah jadi 8,99E+12.',
        ],
    ],
    [
        'version' => 'v2026.12.31',
        'date' => '2026-12-14',
        'items' => [
            'Bon CBD/COD yang masih dalam perjalanan kini bisa diberi foto bon (data lain tetap terkunci sampai barang tiba).',
            'Hak akses baru "Ubah Harga Modal (HPP) Produk": tanpa hak ini kolom modal di Data Master dan Edit Cepat terkunci, dan impor Excel tidak mengubah modal produk lama.',
            'Bayar Hutang Supplier: nilai sisa yang tampil kini bisa dibayar penuh dan bon langsung lunas tanpa sisa "Rp 1"; sisa lama di bawah Rp 1 bisa dilunasi dengan bayar Rp 1. Berlaku juga saat melunasi bon pelanggan.',
        ],
    ],
    [
        'version' => 'v2026.12.30',
        'date' => '2026-12-14',
        'items' => [
            'Teks barcode di kasir, gudang, Data Master, laporan stok, penerimaan barang, dan dokumen stok kini lebih besar, tebal, dan gelap agar mudah dibaca saat penjualan.',
        ],
    ],
    [
        'version' => 'v2026.12.29',
        'date' => '2026-12-14',
        'items' => [
            'Stock Opname dari beranda Gudang kini tercatat di Riwayat Stock Opname dan bisa dikoreksi; gudang opname otomatis memakai gudang akun (tetap bisa diganti).',
            'Koreksi opname kini memakai stok gudang opname itu saja, tidak lagi total semua gudang; Riwayat Opname menampilkan siapa yang membuat dan mengoreksi beserta waktunya.',
            'Form produk: Harga HET paling kiri, dan ada kolom "% dari HET" untuk Harga Modal, Umum, dan Bengkel (harga dihitung otomatis dari HET).',
            'Barcode tampil di detail Item Masuk / Item Keluar / Pindah Gudang dan di form Penerimaan Barang saat barang dipilih.',
            'Kasir dan Gudang bisa diurutkan menurut Nama, Jenis, Merk, atau Harga HET.',
            'Daftar barang di Gudang (tampilan List) bisa dicentang lalu "Salin Baris Terpilih" untuk ditempel ke Excel.',
        ],
    ],
    [
        'version' => 'v2026.12.28',
        'date' => '2026-12-14',
        'items' => [
            'Detail barang di Gudang: baris TOTAL kini menampilkan konversi yang benar (mis. 282 PCS (11 DUS + 18 PCS)), tidak lagi 0 DUS.',
            'Satuan besar seperti PAK tampil di kasir bila satuan dasar produk adalah satuan terkecil (PCS) dan konversinya diisi 1 PAK = 2 PCS; form produk menolak konversi terbalik dengan pesan yang jelas.',
            'Lokasi Rak: kolom Link dan isian "Link Foto" untuk foto rak berupa tautan.',
            'Link per produk (form produk > Link Produk): tampil sebagai tombol Link di sebelah Kartu Stok di daftar Gudang dan kasir; ikut di template impor dan Ekspor untuk Saldo Awal.',
        ],
    ],
    [
        'version' => 'v2026.12.27',
        'date' => '2026-12-14',
        'items' => [
            'Preview Nota di kasir punya tombol "Simpan PDF" (juga setelah transaksi tersimpan) agar nota bisa dikirim ke konsumen; nama berkas = nomor invoice.',
            'Tampilan daftar di kasir dirapikan seperti daftar gudang: muat di layar tanpa geser kanan-kiri, stok per gudang tampil satu baris per gudang.',
            'Tampilan kasir di HP: keranjang belanja pindah ke atas katalog.',
            'Daftar stok di Gudang: tiap gudang + rak selalu satu baris sendiri (3 baris tetap).',
            'Data Master bisa diurutkan menurut barcode (A-Z / Z-A) di tampilan Tabel maupun Gambar.',
            'Foto rak bisa ditempel per produk (form produk > Foto Rak Produk); bila kosong tetap memakai foto rak biasa.',
            'Data Master: tombol "Ekspor untuk Saldo Awal" menghasilkan file template master berisi stok akhir per gudang dan harga modal rata-rata, siap diimpor lagi setelah Reset Data.',
        ],
    ],
    [
        'version' => 'v2026.12.26',
        'date' => '2026-12-13',
        'items' => [
            'Barang yang dicentang Rusak saat void tidak kembali ke stok dan masuk daftar baru "Barang Rusak (Retur)" di menu gudang; nilainya dicatat terpisah sampai diputuskan.',
            'Dari daftar itu barang rusak bisa diretur ke supplier (mengurangi sisa utang bon pembelian asalnya, atau dicatat sebagai piutang retur supplier bila tidak ada bon) atau dibuang (baru dibukukan sebagai Beban Barang Rusak).',
            'Void lama yang sudah ditandai Rusak otomatis masuk daftar Barang Rusak (Retur).',
        ],
    ],
    [
        'version' => 'v2026.12.25',
        'date' => '2026-12-12',
        'items' => [
            'Kasir hanya bisa menjual stok di gudangnya sendiri (mis. kasir Usaha Baru hanya stok gudang Usaha Baru); bila kurang muncul pesan stok gudang yang tersedia. Admin tanpa gudang tetap bisa semua gudang.',
            'Split pembayaran (mis. Tunai + QRIS) tampil per metode beserta nominalnya di pratinjau, struk, dan cetak ulang; split yang sudah diterapkan tidak hilang lagi saat jendela split dibuka ulang.',
            'Tombol Esc menutup jendela yang paling atas di kasir (pratinjau nota, pembayaran, split, lunasi bon, void, retur, detail/kartu stok).',
            'Void: barang yang dicentang Rusak tidak kembali ke stok, tercatat "Rusak" di kartu stok, dan modalnya dibukukan sebagai Beban Barang Rusak.',
        ],
    ],
    [
        'version' => 'v2026.12.24',
        'date' => '2026-12-12',
        'items' => [
            'Simpan Paket Bundling tidak lagi gagal "Server Error" bila satuan bawaan tidak ada; satuan paket otomatis PCS (atau satuan komponen). Bila tetap gagal, layar menampilkan alasan sebenarnya.',
            'Keranjang belanja di kasir memanjang mengikuti jumlah barang, tidak lagi kotak kecil yang harus digulir.',
        ],
    ],
    [
        'version' => 'v2026.12.23',
        'date' => '2026-12-12',
        'items' => [
            'Stok otomatis tanpa pop-up Saldo Awal: penjualan, bon, dan pengerjaan memotong stok 2027 dulu lalu Stok Awal (<2027); Item Masuk tanpa faktur selalu masuk Stok Awal; Item Keluar tanpa bon dan opname kurang memotong Stok Awal dulu lalu stok 2027; opname lebih masuk Stok Awal.',
            'Pilihan pemilik di Item Masuk tanpa faktur dihapus (otomatis Stok Awal). Penerimaan barang dengan faktur dan pindah gudang tidak berubah.',
            'Kartu Stok menampilkan bon pengerjaan yang masih dikerjakan dan bon yang belum lunas (pending/hutang/DP) dengan baris kuning, sehingga saldo kartu sama dengan stok fisik. Setelah lunas atau selesai barisnya otomatis jadi biasa, tanpa dobel.',
        ],
    ],
    [
        'version' => 'v2026.12.22',
        'date' => '2026-12-12',
        'items' => [
            'Kosongkan Data (Reset Data) tidak lagi berakhir "Server Error": backup pengaman sebelum mengosongkan sekarang hemat memori, dan bila tetap gagal layar menampilkan alasan sebenarnya serta apakah data sudah terhapus atau belum.',
            'Proses Kosongkan Data tidak lagi terputus karena batas waktu server saat datanya banyak.',
        ],
    ],
    [
        'version' => 'v2026.12.21',
        'date' => '2026-12-11',
        'items' => [
            'Full Backup Zip tidak lagi gagal "Server Error" pada data besar; backup database sekarang hemat memori. Bila backup gagal, layar menampilkan penyebab sebenarnya.',
            'Pulihkan backup besar (.sql.gz atau Full Backup zip) tidak lagi kehabisan memori, selalu membuat backup pengaman dulu, dan menampilkan "Restore Gagal" beserta penyebabnya bila gagal.',
            'Kartu stok sekarang mencatat Item Keluar, penyesuaian stok, Saldo Awal yang dinolkan, dan bon yang di-void, sehingga saldo kartu sama dengan stok fisik.',
            'Pilihan Saldo Awal saat item keluar / opname: bawaan "potong stok 2027 dulu, Saldo Awal paling akhir" (LIFO), atau "Saldo Awal sudah habis".',
            'Faktur CBD yang barangnya belum datang tampil di kartu stok sebagai "Dalam Perjalanan" tanpa mengubah saldo.',
            'Semua potong stok (kasir, bon, pengerjaan, item keluar, opname, transfer, paket) dijamin LIFO dan dijaga tes otomatis; tulisan FIFO yang tersisa diganti LIFO.',
            'Bon Pengerjaan: tombol "Ubah / Tambah Item" menampilkan barang yang sudah ada dan bisa ubah jumlah, hapus, atau tambah selama dikerjakan; bon pengerjaan yang sudah ditutup juga bisa diubah. Tombol Ubah hanya muncul bila bon memang bisa diubah.',
            'Penerimaan Barang: tambah supplier baru langsung dari formulir, kolom Kode diganti Barcode, kolom Nama lebih lebar dan kolom potongan lebih ringkas.',
            'Kartu stok: barang masuk tanpa faktur tampil sebagai "Item Masuk" dengan nomor dokumennya (MSK-...), bukan "Opname Surplus".',
            'Ubah Bon: nama pelanggan yang diketik di layar ubah sekarang ikut tersimpan bila bon jadi belum lunas; montir dan jenis bon tampil sesuai bon dan tidak berubah saat diubah.',
        ],
    ],
    [
        'version' => 'v2026.12.20',
        'date' => '2026-12-11',
        'items' => [
            'Bon jenis Pengerjaan: untuk motor yang sedang dikerjakan montir, barang bisa ditambah selama pengerjaan dan bon ditutup jadi tagihan setelah selesai.',
            'Kasir bisa diberi izin Transfer Item Antar Gudang di Hak Akses (bawaan mati).',
            'Harga HET tampil di keranjang kasir saja, tidak tercetak di nota maupun pratinjau nota.',
            'Nomor jurnal tidak macet lagi setelah 10.000, sehingga impor master dengan stok awal bisa selesai sampai habis. Nomor dokumen Item Masuk/Keluar/Pindah Gudang juga tidak macet setelah 999 dokumen sehari.',
            'Impor master: baris tanpa KODE ITEM dicocokkan dulu ke produk yang sudah ada (barcode, lalu nama persis) sehingga impor ulang tidak membuat produk dobel; bila barcode milik dua produk berbeda, baris dilewati dan diberi catatan di pratinjau.',
            'Impor master: stok awal dari baris varian atau barcode sama sekarang dijumlah, tidak ada yang terlewat, dan pratinjau memberi peringatan bila baris beda nama digabung ke satu produk.',
            'Istilah \'Base Unit\' di Data Master diganti \'Satuan dasar (satuan terkecil, mis. PCS)\'.',
            'Hasil impor master sekarang menampilkan jumlah stok awal beserta total unitnya (juga di pratinjau sebelum impor).',
            'Tab Bon Pending dan Pengerjaan di kasir bisa disaring per kasir: "Transaksi saya" atau "Semua kasir".',
            'Nilai stok (modal dan jual) di Laporan Stok tampil satu baris utuh, tidak terpotong.',
        ],
    ],
    [
        'version' => 'v2026.12.19',
        'date' => '2026-12-09',
        'items' => [
            'Duplikasi Item: salin produk dari Data Master atau kasir (kasir perlu izin Tambah Item Baru); SKU dan barcode wajib diganti.',
            'Bon Langganan: tanggal jatuh tempo bebas, tanggal ambil per barang, tambah barang ke bon pelanggan yang belum lunas, nota dikelompokkan per tanggal (izin Bon Langganan).',
        ],
    ],
    [
        'version' => 'v2026.12.18',
        'date' => '2026-12-08',
        'items' => [
            'Paket Bundling: kategori yang tampil saat ubah atau tambah paket sekarang selalu sesuai paketnya.',
        ],
    ],
    [
        'version' => 'v2026.12.17',
        'date' => '2026-12-08',
        'items' => [
            'Pilihan satuan (dan pilihan lain yang bisa dicari) sekarang menampilkan semua pilihan saat diklik, bukan hanya pilihan yang sedang terpilih; ganti satuan saat ubah item tersimpan benar; satuan bawaan item baru PCS.',
        ],
    ],
    [
        'version' => 'v2026.12.16',
        'date' => '2026-12-08',
        'items' => [
            'Impor Excel: bila ada baris yang gagal, alasan aslinya sekarang ikut ditampilkan (sebelumnya hanya \'Gagal memproses baris ini\'), supaya penyebabnya bisa langsung diketahui.',
        ],
    ],
    [
        'version' => 'v2026.12.15',
        'date' => '2026-12-08',
        'items' => [
            'Lokasi Rak › Hapus Semua sekarang hanya menghapus rak kosong; rak yang masih dipakai barang dilewati.',
            'Hak akses baru Hapus Data Referensi (lookup & rak): bawaan hanya admin, bisa dinyalakan per peran di Hak Akses.',
        ],
    ],
    [
        'version' => 'v2026.12.14',
        'date' => '2026-12-08',
        'items' => [
            'Master Data › Referensi Lookup: daftar Merk, Satuan, dan Tipe Motor tampil penuh (tidak terpotong lagi) dan punya halaman (paginasi) sendiri per kartu.',
            'Hak akses baru Item Masuk dan Item Keluar: bisa dinyalakan untuk kasir di Peran & Hak Akses (bawaan mati).',
        ],
    ],
    [
        'version' => 'v2026.12.13',
        'date' => '2026-12-07',
        'items' => [
            'Impor Excel: harga yang diformat ribuan di Excel (mis. 1,170,000) sekarang terbaca benar; sebelumnya harga jutaan ditolak dan harga di bawah sejuta bisa terbaca 1000x lebih kecil.',
        ],
    ],
    [
        'version' => 'v2026.12.12',
        'date' => '2026-12-07',
        'items' => [
            'Semua tanggal di aplikasi tampil dengan format dd/mm/yyyy (termasuk kolom isian tanggal, struk, laporan dan ekspor Excel).',
        ],
    ],
    [
        'version' => 'v2026.12.11',
        'date' => '2026-12-07',
        'items' => [
            'Penerimaan bon punya dua tanggal: Tanggal Faktur dan Tanggal Barang Datang (stok dan jurnal persediaan memakai tanggal barang datang).',
            'Lokasi Rak Gudang: tombol Hapus Semua (ikut filter gudang) dan filter per gudang.',
            'Gaji harian: tarif Senin-Sabtu dan Minggu per pegawai, gaji Minggu bisa dibayar tunai atau masuk rekap, uang makan harian yang diambil memotong gaji.',
            'Pegawai bisa dinonaktifkan (sudah keluar): data dan riwayat tetap ada, tidak muncul lagi di absensi, akun login ikut dinonaktifkan.',
        ],
    ],
    [
        'version' => 'v2026.12.10',
        'date' => '2026-12-06',
        'items' => [
            'Riwayat Penjualan: kasir otomatis melihat transaksinya sendiri, ada filter untuk melihat semua kasir.',
            'Struk: catatan bon ikut tercetak.',
            'Item Masuk, Item Keluar dan Pindah Gudang: banyak barang sekaligus (daftar dulu baru simpan), ada riwayat dokumen dan bisa diubah.',
            'Form Paket Bundling menampilkan barcode dan merk komponen; Dasbor Gudang punya tab Produk / Jasa / Non-Inventaris / Bundling.',
        ],
    ],
    [
        'version' => 'v2026.12.09',
        'date' => '2026-12-06',
        'items' => [
            'Kasir: tab Bundling di katalog.',
            'Kasir: paket bundling di bon tampil beserta komponennya (qty dan harga komponen bisa diubah).',
            'Paket Bundling: tab sendiri (Produk / Jasa / Non-Inventaris / Bundling), tombol Ubah di Daftar Paket Aktif, tampil harga HET dan harga jual, Detail Produk menampilkan daftar komponen; paket tidak lagi muncul di Stock Opname dan tidak bisa punya stok sendiri.',
            'Stock Opname: HPP satuan otomatis terisi harga HET; template import Data Master diperbaiki.',
        ],
    ],
    [
        'version' => 'v2026.12.08',
        'date' => '2026-12-06',
        'items' => [
            'Daftar Staf bisa diurutkan per kolom (klik judul kolom).',
            'Daftar Kehadiran diurutkan berdasarkan jabatan.',
            'Import Stock Opname: tombol Download Template.',
            'Backup: tombol Pulihkan dari file di komputer (file .sql/.sql.gz hasil backup aplikasi), dengan backup otomatis sebelum memulihkan.',
            'Bayar Piutang tidak lagi gagal dengan pesan "CSRF token mismatch".',
        ],
    ],
    [
        'version' => 'v2026.12.07',
        'date' => '2026-12-06',
        'items' => [
            'Kasir: jumlah barang di keranjang bisa diketik langsung.',
            'Kasir: katalog dibagi tab Produk / Jasa / Non-Inventaris.',
            'Kasir: kolom Biaya Jasa manual dihapus; jasa dimasukkan sebagai item Jasa di keranjang (PPN jasa tetap bisa diatur per transaksi).',
            'Daftar barang di Master Data (dan Katalog) dibagi tab Produk / Jasa / Non-Inventaris; pilihan Supplier di Tambah Bon bisa diketik untuk mencari.',
            'Hak Akses: saklar baru "Lihat Kartu Stok" untuk tiap peran.',
        ],
    ],
    [
        'version' => 'v2026.12.06',
        'date' => '2026-12-06',
        'items' => [
            'Halaman dengan data banyak (Master Data, Katalog, Laporan Stok / Kartu Stok, Stok Aktual, Riwayat Penjualan, Cek Stok Pegawai) kini memuat per halaman dan mencari di server, sehingga terbuka dalam hitungan detik meski barang belasan ribu.',
            'Kartu Stok memilih barang lewat kotak pencarian (bukan daftar belasan ribu pilihan); Export CSV Laporan Stok tetap memuat semua barang sesuai filter.',
            'Dashboard Admin, Laporan Keuangan, Neraca Saldo, dan daftar Piutang Pelanggan jauh lebih cepat (ratusan query digabung jadi beberapa query); indeks database ditambah untuk daftar barang, stok, penjualan, jurnal, dan log audit.',
            'Sidebar selalu mengikuti peran dan hak akses pengguna: kasir/gudang yang membuka modul admin (mis. Kartu Stok) tetap melihat sidebar miliknya, menu tampil sesuai hak akses yang diatur admin.',
            'Peran yang diberi hak Laporan Stok, Master Data, Penerimaan, Rak, atau Stok Opname kini bisa memuat data halamannya (sebelumnya muncul "Gagal memuat data"); kartu Total Produk di Laporan Stok tidak lagi menghitung barang yang sudah dihapus.',
        ],
    ],
    [
        'version' => 'v2026.12.05',
        'date' => '2026-12-05',
        'items' => [
            'Tampilan kasir di HP: informasi pelanggan dan pembayaran dipindah ke atas.',
            'Tipe barang baru Non-Inventaris (contoh baut, mur, skrup): dijual tanpa cek stok, tetap tercatat sebagai penjualan barang; pembeliannya langsung jadi biaya/HPP tanpa menambah stok.',
        ],
    ],
    [
        'version' => 'v2026.12.04',
        'date' => '2026-12-04',
        'items' => [
            'Stok opname: kolom Rak diganti Merk.',
            'Di menu Gudang ada tombol Kartu Stok di sebelah tombol Riwayat; tampilan barang di Kasir kini punya tombol Detail, Riwayat, dan Kartu Stok.',
            'Kasbon pegawai: ada riwayat, ubah, hapus, dan tombol Lunas bila pegawai membayar sebelum tanggal gajian; utang pegawai juga bisa dihapus.',
            'Kalender absensi menampilkan indikator kasbon dan tanggal gajian.',
            'Memilih barang di Item Masuk, Item Keluar, Pindah Gudang, dan Stok Opname cukup diketik lalu daftar muncul ke bawah.',
            'Semua pilihan yang panjang (barang, pelanggan, supplier, pegawai, merk, kategori, gudang, rak, entitas, akun) kini bisa diketik tanpa dropdown, jadi tidak menutupi layar dan nama tidak terpotong.',
            'Pencarian barang menampilkan barcode dan merk.',
            'Angka harga dan nominal uang di semua menu kini memakai titik ribuan (contoh 100.000).',
            'Keranjang kasir: pilihan satuan pcs/dus/set beserta keterangan isi per satuan (1 set = berapa pcs), tidak ikut tercetak di bon.',
            'Semua foto yang diunggah (produk, rak, bon masuk, struk biaya) otomatis dikompres agar tidak lebih dari 5 MB.',
            'Item Keluar bisa memilih gudang asal.',
            'Stock opname: pemilik stok lebih bisa dipilih per barang.',
            'Setoran Tutup Toko menampilkan batas kas ABC dengan jelas.',
            'Menu Tutup Buku Akhir Tahun: omzet setahun dipindah jadi Modal Awal tahun berikutnya; Modal Awal dipisah per tahun dan pembayaran dari Modal Awal otomatis memakai yang paling lama dulu.',
            'Entitas bisa ditandai PKP atau non-PKP; PPN hanya dipungut untuk barang/jasa milik entitas PKP.',
        ],
    ],
    [
        'version' => 'v2026.12.03',
        'date' => '2026-12-03',
        'items' => [
            'Pemotongan stok kini LIFO lintas gudang: barang masuk terbaru terjual lebih dulu, stok saldo awal paling akhir.',
            'Pembukuan kini per entitas NPWP (MISYANTO, BILIAM, DANIEL) plus ENTITAS ABC untuk kas kasir, jasa, gaji, dan piutang pelanggan; stok saldo awal sebelum 2027 dibukukan terpisah.',
            'Penjualan kasir dicatat di ENTITAS ABC dan otomatis menimbulkan piutang/utang antar entitas ke pemilik barang (dasar harga jual atau HPP, dipilih di Pengaturan Pajak); pembayaran hutang supplier bisa dipilih dibayar dari entitas mana.',
            'Pengeluaran (OPEX) bisa dibebankan ke satu entitas (100%) atau dibagi persen antar entitas; Laporan Keuangan bisa difilter per entitas.',
            'Bon masuk wajib memilih Entitas Faktur (pemilik NPWP) dan gudang tujuan; stok masuk, keluar, dan opname menanyakan pemilik stok serta pilihan memakai atau melewati stok saldo awal.',
            'Laporan baru Mutasi per Entitas: stok masuk/keluar/sisa per pemilik NPWP, saldo awal, dan posisi Entitas ABC, bisa diunduh Excel/CSV.',
            'Menu Setoran Tutup Toko: uang di kas bersama (ABC) diserahkan ke tiap pemilik sesuai barang yang laku plus bagian jasa.',
            'Pendapatan jasa otomatis dibagi rata ke 3 pemilik; uang stok saldo awal masuk Modal Awal dan bisa dipakai membayar faktur, gaji, dan biaya.',
        ],
    ],
    [
        'version' => 'v2026.12.02',
        'date' => '2026-12-02',
        'items' => [
            'Tombol Cek Stok di beranda kasir kini langsung membuka pencarian barang.',
            'Split Pembayaran kini bisa memakai QRIS.',
        ],
    ],
    [
        'version' => 'v2026.12.01',
        'date' => '2026-12-01',
        'items' => [
            'Bon masuk kini bisa CBD atau COD: saat simpan ditanya "Barang sudah datang?". Bon CBD punya tab sendiri dan tombol "Barang sudah datang" untuk memasukkan stok.',
            'Bon masuk bisa diubah (jumlah, harga, potongan, PPN); stok dan pembukuan ikut menyesuaikan.',
            'Foto bon bisa lebih dari satu, produk dicari dengan mengetik (tanpa daftar panjang), dan potongan bisa diubah langsung di tabel.',
            'Hak akses baru "Hak Ubah & Batal": admin mencentang di Pengaturan > Hak Akses siapa yang boleh mengubah bon penjualan, bon masuk, dan membatalkan opname (kasir/gudang).',
            'Bon penjualan (lunas/pending) bisa diubah oleh pengguna yang diberi hak.',
            'Slip gaji kini punya kolom Bonus yang ikut masuk gaji bersih.',
            'Kartu stok punya tombol Lihat/Ubah untuk membuka bon asalnya.',
            'Halaman pilih peran: sapaan "Selamat datang" tanpa nama.',
            'Keranjang kasir: harga satuan bisa diubah dan ada kolom Total.',
            'Tampilan bon kasir memuat gambar, barcode, harga satuan dan total.',
        ],
    ],
    [
        'version' => 'v2026.11.30.4',
        'date' => '2026-11-30',
        'items' => [
            'Kasir: tampilan di layar laptop 1024 px dirapikan (keranjang tidak lagi terpotong).',
            'Kasir: tambah barang ke keranjang di PC kini ditandai kedipan hijau pada baris keranjang, tanpa notifikasi yang menutupi layar.',
            'Tombol-tombol kecil di HP (tab, sakelar, tautan Foto, tombol keranjang) diperbesar agar mudah disentuh.',
            'Jendela Item Baru di penerimaan barang lebih rapi di HP posisi miring.',
        ],
    ],
    [
        'version' => 'v2026.11.30.3',
        'date' => '2026-11-30',
        'items' => [
            'Tampilan di HP (tegak dan miring), tablet, dan PC dirapikan di semua halaman: tidak ada lagi tombol atau tulisan yang terpotong, dan jendela isian bisa digulir sampai tombol Simpan.',
            'Kasir di HP: total belanja tidak lagi menimpa pilihan kasir/montir, kartu produk lebih lega, dan tombol lebih mudah disentuh.',
            'Lokasi Rak Gudang di Master Data kini bisa dicari dan disaring per gudang, dengan halaman bernomor.',
            'Foto rak di Cari Barang dan Detail produk kini sesuai rak di tiap gudang (bukan foto produk); gudang tanpa foto rak menampilkan "Tidak ada foto".',
        ],
    ],
    [
        'version' => 'v2026.11.30.2',
        'date' => '2026-11-30',
        'items' => [
            'Versi terpasang dan riwayat update kini tampil di aplikasi (Pengaturan > Riwayat Update, dan versi di bawah menu samping).',
            'Tampilan halaman pilih peran dan login dirapikan untuk HP posisi miring.',
            'Harga Modal, HET, dan Harga Jual ditampilkan berderet (kolom terpisah) di Master Data, kasir, dan gudang; kasir dan gudang kini melihat harga modal.',
            'Nama produk ditampilkan utuh (tidak terpotong) di kartu dan daftar produk.',
        ],
    ],
    [
        'version' => 'v2026.11.30.1',
        'date' => '2026-11-30',
        'items' => [
            'Perbaikan error saat menyimpan data pegawai (Tambah Pegawai tidak lagi gagal karena akun login lama).',
            'Aplikasi di PC kasir kini memperbarui diri otomatis setiap hari; data dicadangkan dulu sebelum update.',
        ],
    ],
    [
        'version' => 'v2026.11.30',
        'date' => '2026-11-30',
        'items' => [
            'Akun login kini bisa dihubungkan ke data pegawai (di form Pegawai dan Akun Pengguna).',
            'Dasbor pegawai tidak lagi menggantung saat dibuka.',
            'Tabel akun pengguna dibuat selebar halaman.',
        ],
    ],
    [
        'version' => 'v2026.11.29.1',
        'date' => '2026-11-29',
        'items' => [
            'Perbaikan paket pemasangan: aplikasi kini diunduh dari GitHub (GHCR), tanpa perlu menyalin berkas besar.',
        ],
    ],
    [
        'version' => 'v2026.11.29',
        'date' => '2026-11-29',
        'items' => [
            'Pemasangan berpindah ke GitHub (GHCR); update cukup mengunduh versi baru.',
            'Pencarian langsung menyaring tabel (nama, keterangan, kata kunci, persamaan kata).',
            'Pengaturan struk untuk printer 58 mm; pembayaran QRIS dicatat melalui mesin EDC.',
            'Status Lunas/Pending dan daftar Bon Pending di kasir.',
            'Opname stok memakai bilangan bulat dan tanpa tampilan HPP; transfer gudang punya daftar dan stok real-time.',
        ],
    ],
    [
        'version' => 'v2026.11.28',
        'date' => '2026-11-28',
        'items' => [
            'Pemasangan pertama di PC bengkel.',
            'Kartu produk seragam (stok dan rak per gudang), jasa bisa dijual sebagai item di kasir, fitur Reset Data.',
        ],
    ],
];
