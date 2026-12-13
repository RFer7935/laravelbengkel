# Daftar penjaga regresi keluhan Koko, K100 - K130 (5 - 12 Des 2026)

Tujuan: setiap masalah yang pernah dikeluhkan Ko dan sudah kita perbaiki dijaga tes otomatis yang GAGAL bila masalahnya kembali.
Tes dijalankan di GitHub Actions (`tests.yml`) sebelum tiap rilis. Dasar: `origin/lb-rilis-1225` (885c73f, v2026.12.25).
Pembagian: bagian ini K131b (brief K100 - K130). Bagian K26 - K99x ada di `docs/regresi-koko-a.md`.

Status: `DIJAGA` = tes lama yang sudah dibuka dan benar-benar menguji perilaku; `DITAMBAH` = tes baru K131b
(`tests/Feature/Regresi/RegresiB*.php`); `TIDAK BISA DIUJI OTOMATIS` = alasan + pengganti; `RIO` = milik developer lain, tidak dibekukan.

Tanda "(teks)" = asersi teks-sumber Blade/JS (cocok untuk perubahan murni tampilan). Tanpa tanda = asersi HTTP/layanan/basis data.

| Tanggal | Keluhan | Brief / perbaikan | Tes penjaga | Status |
|---|---|---|---|---|
| 5 Des 16:41 | Jumlah di keranjang kasir tidak bisa diketik | K100a | `K100aPosTest::test_source_qty_diketik_tab_katalog_dan_biaya_jasa_dihapus` (teks) | DIJAGA |
| 5 Des 17:24 | Katalog kasir/gudang/admin tercampur, minta tab Produk / Jasa / Non-Inventaris | K100a, K100b | `K100bProductTypeTabsTest::test_index_filters_by_type_with_pagination_meta_and_counts`, `K100aPosTest::test_api_products_memfilter_product_type`, `K103cBundlingGudangUiTest::test_gudang_lists_each_type_with_counts` | DIJAGA |
| 5 Des 17:27 | Kolom Biaya Jasa manual dihapus; jasa masuk keranjang (PPN jasa, bon lama tetap terbaca) | K100a | `K100aPosTest::test_item_jasa_di_keranjang_tanpa_service_fee_jurnal_benar`, `::test_bon_lama_dengan_service_fee_manual_tetap_terbaca`, `::test_komisi_montir_menghitung_item_jasa_dan_biaya_jasa_lama` | DIJAGA |
| 5 Des 16:43 | Pilihan supplier harus bisa diketik | K100b | `Regresi\RegresiBTampilanTest::test_k100b_semua_select_supplier_bisa_diketik` (teks, memindai semua Blade) | DITAMBAH |
| 5 Des 17:32 | Faktor konversi masih tampil desimal (3.000000) | K100b | `K100bConversionFormatTest` (4 tes) (teks) | DIJAGA |
| 5 Des 17:20 | Saklar hak akses "Lihat Kartu Stok" untuk semua peran | K100c | `K100cKartuStokPermissionTest` (6 tes: API 200/403, halaman, migrasi idempoten) | DIJAGA |
| 5 Des 17:38 | Tombol restore manual dari file komputer | K101a | `K101aRestoreFromFileTest` (403, file tidak valid 422, .sql/.sql.gz); kartu di layar: `RegresiBTampilanTest::test_k101a_kartu_pulihkan_dari_file_ada` (teks) | DIJAGA + DITAMBAH |
| 5 Des 17:45 | Daftar Staf bisa diurutkan | K101b | `K101bSortTemplateTest::test_staff_list_has_sortable_headers_and_position_default` (teks) | DIJAGA |
| 5 Des 17:46 | Daftar Kehadiran urut jabatan, simpan tetap benar | K101b | `K101bSortTemplateTest::test_attendance_sorted_by_position_and_save_reads_row_ids` | DIJAGA |
| 5 Des 17:47 | Template file Import Stock Opname | K101b | `K101bSortTemplateTest::test_template_download_filled_in_passes_import_preview` | DIJAGA |
| 5 Des 17:48 | "CSRF token mismatch" saat Bayar Piutang | K101c | `K101cCsrfPiutangTest` (3 tes: pembungkus fetch pusat kirim token + tangani 419, kedua halaman piutang, endpoint token). Penolakan 419 sungguhan tidak bisa diuji karena CSRF dimatikan di lingkungan tes; yang dijaga adalah pembungkus yang menyebabkannya | DIJAGA (419 asli: TIDAK BISA DIUJI OTOMATIS) |
| 5 Des 18:15 | Paket Bundling: tombol Ubah, dua harga (HET + jual), tab Bundling terpisah | K102a | `K102aBundlingTest::test_products_index_has_bundle_tab_and_product_tab_excludes_bundles`, `::test_bundles_api_exposes_het_total_and_update_edits_name_sku_category_components`; tombol di layar: `RegresiBTampilanTest::test_k102a_master_data_punya_ubah_paket_dan_tab_bundling` (teks) | DIJAGA + DITAMBAH |
| 5 Des 18:17 | Bundling muncul dan bisa di-opname, lalu tampil stok 1 di kasir | K102a | `K102aBundlingTest::test_opname_search_and_import_preview_hide_bundles`, `::test_stock_endpoints_reject_bundle_with_422`, `::test_low_stock_and_stock_actual_skip_bundles`, `::test_data_fix_migration_zeroes_bundle_batches_and_balances_journal` | DIJAGA |
| 5 Des 18:18 | Detail bundling memuat daftar komponen (barcode, nama, merk, rak, stok, HET, harga) | K102a | `K102aBundlingTest::test_bundle_availability_and_component_detail_come_from_components` | DIJAGA |
| 5 Des 18:20 | Bon menampilkan komponen paket bundling, qty/harga bisa diedit | K102b | `K102bBundlePosTest` (8 tes: baris komponen = total paket, stok per komponen, edit, retur satu komponen, ubah bon) | DIJAGA |
| 5 Des 18:26 | Opname: HPP satuan terisi HET dulu | K102c | `K102cOpnameTemplateTest::test_opname_prefills_hpp_with_het` (teks, lemah) + sisi server `Regresi\RegresiBOpnameTest::test_opname_lebih_memakai_hpp_satuan_yang_dikirim_layar` dan `::test_opname_lebih_tanpa_hpp_sama_sekali_ditolak_422` | DIJAGA (teks) + DITAMBAH |
| 5 Des 18:05 | Template import data master rusak (274 byte) | K102c, K102d | `K102cOpnameTemplateTest::test_xlsx_template_headers_and_examples_are_recognized_by_importer`, `::test_csv_template_has_bom_semicolons_examples_and_round_trips` | DIJAGA |
| 6 Des 08:52 | Riwayat penjualan default hanya transaksi kasir itu, filter semua kasir | K103a | `K103aRiwayatStrukTest::test_cashier_filter_default_me_all_and_other_id` | DIJAGA |
| 6 Des 11:36 | Catatan bon tidak tercetak di struk 58 mm | K103a | `K103aRiwayatStrukTest::test_note_is_saved_and_returned_by_sale_detail_used_for_print`, `::test_every_receipt_template_renders_the_note` (teks) | DIJAGA |
| 6 Des 10:18, 10:19 | Item Masuk / Keluar / Pindah Gudang banyak barang sekaligus, ada riwayat, bisa diubah | K103b | `K103bStockDocumentTest` (18 tes: multi-baris, semua-atau-tidak-sama-sekali, ubah/batal membalik jurnal, 300 baris) | DIJAGA |
| 6 Des 10:45 | Form bundling menampilkan barcode dan merk komponen | K103c | `K103cBundlingGudangUiTest::test_picker_search_api_returns_barcode_and_brand`, `::test_bundle_api_components_carry_barcode_and_brand_for_the_edit_form` | DIJAGA |
| 6 Des 10:47 | Dasbor Gudang "Cari Barang" belum punya tab jenis barang | K103c | `K103cBundlingGudangUiTest::test_gudang_page_has_type_tabs_in_source` (teks), `::test_gudang_lists_each_type_with_counts` | DIJAGA |
| 7 Des 11:39 | Penerimaan bon punya dua tanggal (faktur, barang datang) | K105a | `K105aReceivingTwoDatesTest` (5 tes: batch dan jurnal memakai tanggal datang); label di formulir: `RegresiBTampilanTest::test_k105a_form_penerimaan_punya_dua_tanggal` (teks) | DIJAGA + DITAMBAH |
| 7 Des 13:31 | Semua tanggal tampil dd/mm/yyyy | K106 | `K106TanggalTest` (helper PHP, ekspor sel B2 = 07/12/2026, pemuat JS); sapuan seluruh Blade: `RegresiBTampilanTest::test_k106_tidak_ada_format_tanggal_non_indonesia_di_tampilan` (teks) | DIJAGA + DITAMBAH |
| 7 Des 13:35 | Instaler satu berkas untuk PC baru | K104 | Perilaku .bat/PowerShell butuh Windows + Docker Desktop, TIDAK BISA DIUJI OTOMATIS. Pengganti: `Regresi\RegresiBRahasiaTest` (token GitHub / APP_KEY tidak pernah ter-commit; perakit menolak tanpa token; login GHCR lewat stdin) | TIDAK BISA DIUJI OTOMATIS + DITAMBAH |
| 7 Des 16:27 | Lokasi rak: tombol Hapus Semua + filter per gudang | K105c | `K105cRackBulkDeleteTest` (4 tes) | DIJAGA |
| 7 Des 16:55 | Skema gaji harian + Minggu tunai/rekap + uang makan | K105d | `K105dDailyPayrollTest` (10 tes: snapshot tarif, jurnal, payroll, ubah/hapus membalik) | DIJAGA |
| 7 Des 16:57 | Pegawai keluar: nonaktifkan, tidak dihapus, hilang dari absensi | K105d | `K105dInactiveEmployeeTest` (4 tes: tersembunyi, riwayat utuh, login ditolak, aktifkan lagi) | DIJAGA |
| 7 Des 22:01 | Impor Excel: harga berformat ribuan (1,170,000) ditolak / terbaca 1000x lebih kecil | K107 | `K107ImportNumberFormatTest` (master + opname + parser) | DIJAGA |
| 8 Des 08:06 | Kartu Merk/Satuan/Tipe Motor di Referensi Lookup terpotong | K108 | `Regresi\RegresiBTampilanTest::test_k108_kartu_lookup_tidak_terpotong_dan_berpaginasi` (teks). Murni tata letak; ukuran piksel tidak bisa diuji otomatis, yang dijaga: tabel `data-paginate` dan tidak ada `max-h-` | DITAMBAH |
| 8 Des 08:07 | Saklar Item Masuk / Item Keluar untuk kasir | K109 | `K109KasirItemMasukKeluarTest` (5 tes: 403, hanya jenis diizinkan, migrasi idempoten) | DIJAGA |
| 8 Des 09:19 | Hapus Semua rak hanya rak kosong | K110 | `K110HapusRakLookupTest::test_hapus_semua_rak_hanya_rak_kosong`, `K105cRackBulkDeleteTest::test_bulk_delete_only_removes_empty_racks_of_filtered_warehouse` | DIJAGA |
| 8 Des 09:27 | Izin terpisah untuk menghapus data referensi | K110 | `K110HapusRakLookupTest::test_tanpa_izin_hapus_data_referensi_gudang_403_tapi_buat_dan_ubah_boleh`, `::test_dengan_izin_atau_super_admin_hapus_berhasil_dan_tombol_tampil` | DIJAGA |
| 8 Des (impor 15.154 baris) | Semua baris gagal dengan pesan umum, alasan asli tersembunyi | K111 | `K111ImportFailureReasonTest` (4 tes: DomainException, QueryException tanpa SQL, terpotong 200 karakter) | DIJAGA |
| 8 Des 17:52 | Dropdown satuan hanya menampilkan "Dus"; satuan bawaan harus PCS | K113 | `Regresi\RegresiBTampilanTest::test_k113_dropdown_terbuka_penuh_dan_satuan_bawaan_pcs` (teks; perilaku klik butuh browser) | DITAMBAH |
| 8 Des | Kategori Paket Bundling basi saat Ubah / Tambah paket | K114 | `Regresi\RegresiBTampilanTest::test_k114_label_kategori_paket_disegarkan_setiap_nilai_diisi_lewat_kode` (teks) | DITAMBAH |
| 8 - 9 Des | Duplikasi item dan bon langganan (fitur Rio); celah bon tunai, bundling, barcode unik, migrasi ditutup K115 | K112 (Rio), K115 (kita) | Bagian kita: `K115BonLanggananDuplikasiTest` (12 tes: bon tunai/lunas/void 422, stok, jurnal, bundling, barcode). Fitur bon langganan, HET, transfer gudang, ABC: tidak dibekukan | RIO + DIJAGA (celah K115) |
| 9 Des | Nomor jurnal berhenti di 10000, impor master gagal massal | K117 | `K117JournalNumberTest`, `K117SequenceNumberTest` (termasuk penjaga yang memindai `app/` agar tidak ada pembuat nomor urut di luar helper) | DIJAGA |
| 9 Des | Impor ulang berkas kode item kosong menggandakan produk | K117 | `K117ReimportBlankKodeTest` (3 tes) | DIJAGA |
| 9 Des | Impor master membuang stok awal baris yang digabung (12 unit) | K117b | `K117bStokVarianTest` (4 tes, total pratinjau = jumlah semua sel) | DIJAGA |
| 9 Des | HET tidak boleh tercetak di nota | K117b | `K117bNotaTanpaHetTest` (teks) | DIJAGA |
| 9 - 10 Des | Daftar bon terbuka bisa difilter per kasir | K118 (tugas 1) | `K118LaporanKoTest::test_open_bill_endpoint_filters_by_cashier`. Tugas 2 - 4 K118 dikerjakan Rio | DIJAGA + RIO |
| 11 Des | Item keluar / item masuk tanpa faktur tidak muncul di kartu stok | K120, K120b | `K120StockCardTest` (12 tes, termasuk penjaga yang memindai semua `event_type` yang ditulis di `app/`) | DIJAGA |
| 11 Des | Kartu stok: CBD belum datang tampil "Dalam Perjalanan" | K120 | `K120StockCardTest::test_cbd_not_arrived_shows_info_row_without_changing_balance_then_normal_row_after_arrival` | DIJAGA |
| 11 Des | Popup Saldo Awal salah paham; sistem harus jual stok 2027 dulu | K120 -> K126 | `K126AutoBucketTest` (10 tes, termasuk `test_halaman_tanpa_popup_dan_ada_petunjuk`, `test_penjualan_tetap_2027_dulu_lalu_stok_awal`) | DIJAGA |
| 11 Des | Bukti LIFO benar-benar dipakai di setiap jalur stok | K124 | `K124LifoGuardTest` (14 tes), `K124LifoStaticGuardTest` (memindai `app/` dari pemotongan batch di luar pemilih bersama) | DIJAGA |
| 11 Des | Full Backup Zip: "Server Error" | K121 | `K121BackupFullTest` (5 tes: dump dialirkan, gagal -> JSON bukan 500 kosong); layar menampilkan pesan: `RegresiBTampilanTest::test_k121_k125_layar_backup_dan_reset_menampilkan_pesan_server` (teks) | DIJAGA + DITAMBAH |
| 11 Des | Restore backup besar tidak boleh memuat seluruh dump ke memori | K121b | `K121bRestoreStreamTest` (4 tes: 80 MB dialirkan, batas lonjakan memori, zip, berkas rusak) | DIJAGA |
| 11 Des | Kosongkan Data: "Server Error" | K125 | `K125ResetDataErrorTest` (3 tes: TypeError -> JSON 500 beralasan, backup gagal tidak menghapus apa pun); layar: `RegresiBTampilanTest::test_k121_k125_...` (teks) | DIJAGA + DITAMBAH |
| 11 Des | Bon pengerjaan: lihat dan ubah item selama dikerjakan; Ubah pada bon selesai | K122 | `K122BonPengerjaanUbahTest` (11 tes: stok, jurnal, WIP, izin, kredit/void ditolak, tombol POS selaras) | DIJAGA |
| 11 Des | Ubah bon: nama pelanggan yang diketik diabaikan (422) | K122b | `K122bUbahBonNamaPelangganTest` (5 tes) | DIJAGA |
| 11 Des | Form penerimaan: supplier baru dari form, kolom barcode (bukan SKU), nama lebar | K123 | `K123ReceivingFormTest` (supplier 201/422/403, lookup + detail memuat barcode); header dan lebar kolom: `RegresiBTampilanTest::test_k123_form_penerimaan_barcode_nama_lebar_dan_supplier_baru` (teks) | DIJAGA + DITAMBAH |
| 12 Des | Kartu stok tidak menampilkan bon pending / pengerjaan (selisih 1 unit) | K127 | `K127StockCardPendingBonTest` (5 tes, termasuk edit qty 2 -> 5 dan tanpa baris ganda); warna kuning di dua layar: `RegresiBTampilanTest::test_k127_kartu_stok_menandai_bon_pending_kuning` (teks) | DIJAGA + DITAMBAH |
| 12 Des 17:01 | Simpan Paket Bundling "Server Error" (id satuan di-hardcode 1) | K128 | `K128BundleSaveTest` (4 tes); penjaga `base_unit_id => 1` tak muncul lagi di seluruh `app/`: `RegresiBTampilanTest::test_k128_bundle_tidak_memakai_base_unit_id_hardcode` (teks) | DIJAGA + DITAMBAH |
| 12 Des | Daftar keranjang POS terlalu kecil (kotak gulir `max-h-80`) | K128 (B) | `RegresiBTampilanTest::test_k128_daftar_keranjang_pos_tanpa_tinggi_tetap` (teks). Tinggi sebenarnya tidak bisa diukur tanpa browser | DITAMBAH |
| 12 Des 17:37 | Kasir hanya boleh menjual stok gudangnya sendiri (43 terjual padahal 8) | K129 | `K129KasirPerGudangTest::test_kasir_usaha_can_sell_only_own_warehouse_stock`, `::test_edit_bon_cannot_exceed_own_warehouse_stock`, `::test_user_without_warehouse_can_still_sell_across_warehouses` | DIJAGA |
| 12 Des 17:39 | Pembayaran split tidak tampil di pratinjau dan struk | K129 | `K129KasirPerGudangTest::test_split_payment_is_stored_and_returned_for_preview_and_reprint`, `::test_pos_view_renders_each_split_line_and_esc_covers_every_modal` (teks) | DIJAGA |
| 12 Des | Esc menutup modal teratas di kasir | K129 | `K129KasirPerGudangTest::test_pos_view_renders_each_split_line_and_esc_covers_every_modal` (teks; perilaku tombol butuh browser) | DIJAGA (teks) |
| 12 Des 17:14 | Void: barang Rusak tidak kembali ke stok (sejak K132 nilainya parkir di 1-2050, bukan langsung 6-4003) | K130 + K132 | `K130VoidRusakTest` (3 tes: stok, kartu stok selaras, 1-2050 = HPP dan 6-4003 = 0, jurnal seimbang); centang di modal: `RegresiBTampilanTest::test_k130_modal_void_mengirim_damaged_items` (teks) | DIJAGA + DITAMBAH |
| 12 Des 17:15 - 13 Des | Barang rusak dari void tidak kembali ke stok, dicatat terpisah "Barang Rusak (Retur)", bisa diretur ke supplier atau dibuang | K132 | `K132BarangRusakReturTest` (9 tes: baris menunggu retur + 1-2050, retur tanpa bon (1-1240 didebit, utang tak disentuh, batch tak tersentuh, tak bisa dua kali), retur dari bon (sisa utang bon turun, bayar penuh lama ditolak), supplier harus sama dengan bon, buang ke 6-4003, bundle satu baris per komponen, backfill data K130 idempoten, buku pemilik, izin kasir 403 / gudang 200) | DITAMBAH |
| 13 Des 14:55 - 22:46 | Daftar gudang: chip stok/rak nyasar 2 per baris; Data Master tak bisa diurut barcode; foto rak ingin menempel pada produk | K134 | `K134GudangMasterRakTest` (urut barcode asc/desc + halaman server + kosong di akhir; foto rak produk menimpa foto rak dan kembali bila dihapus; teks view: chip satu per baris, kolom/urut barcode, kolom foto rak) | DITAMBAH |
| 13 Des 10:13 + 14:54 | Preview Nota POS: tombol Simpan PDF (nama berkas = nomor invoice, tanpa HPP); daftar kasir muat tanpa geser datar seperti daftar gudang | K133 | `K133SalePdfTest` (5 tes; kelima: keranjang HP paling atas, `K98bPosMobileTest` disesuaikan; PDF 200 + application/pdf untuk kasir/admin, 401 tanpa login, 403 gudang, sumber PDF tanpa HPP/modal batch; tombol POS + tata letak daftar bertumpuk) | DITAMBAH |

## Yang sengaja tidak dibekukan (RIO)
K112 (duplikasi item, bon langganan), K116 (bon pengerjaan oleh Rio, izin `transfer_stok`, HET di keranjang), K118 tugas 2 - 4 (HET cadangan, izin transfer, tiga jenis bon).
Perbaikan KITA di atasnya (K115, K118 tugas 1, K122 yang memakai bon pengerjaan Rio) tetap punya tes di tabel di atas.

## Cara kerja penjaga baru
- `tests/Feature/Regresi/RegresiBTampilanTest.php`: asersi teks-sumber untuk keluhan murni tampilan (tab, label, kolom, tinggi daftar, tanggal). Cepat, tanpa basis data.
- `tests/Feature/Regresi/RegresiBOpnameTest.php`: HPP satuan opname "Lebih" (HET) benar-benar menjadi biaya batch.
- `tests/Feature/Regresi/RegresiBRahasiaTest.php`: pemasang PC baru tidak membocorkan token / APP_KEY.
