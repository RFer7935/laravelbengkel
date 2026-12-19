<?php

namespace Tests\Feature\Regresi;

use Tests\TestCase;

/**
 * K131b: penjaga keluhan Ko 6-12 Des yang murni tampilan (Blade/JS) dan tidak bisa dicek lewat HTTP.
 * Asersi teks-sumber: gagal bila potongan kode penyebab bug muncul lagi / perbaikan hilang.
 */
class RegresiBTampilanTest extends TestCase
{
    private function src(string $rel): string
    {
        $s = file_get_contents(base_path($rel));
        $this->assertNotFalse($s, $rel);

        return $s;
    }

    /** Ko 8 Des 08:06 "ini masih kepotong ya" (K108): kartu Merk/Satuan/Tipe Motor tanpa kotak gulir kecil, berpaginasi. */
    public function test_k108_kartu_lookup_tidak_terpotong_dan_berpaginasi(): void
    {
        $blade = $this->src('resources/views/admin/master-data.blade.php');
        foreach (['list-brand', 'list-unit', 'list-motorcycle-type'] as $id) {
            $this->assertMatchesRegularExpression('#<table[^>]*data-paginate[^>]*>\s*<tbody id="' . $id . '"#', $blade, "$id harus di dalam tabel berpaginasi");
            $this->assertDoesNotMatchRegularExpression('#<(ul|tbody|div)[^>]*id="' . $id . '"[^>]*max-h-#', $blade, "$id tidak boleh kembali ke kotak max-h");
        }
    }

    /** Ko 8 Des 17:52 satuan "hanya muncul dus" (K113): klik membuka SELURUH daftar, bukan disaring label aktif. */
    public function test_k113_dropdown_terbuka_penuh_dan_satuan_bawaan_pcs(): void
    {
        $js = $this->src('public/js/searchable-select.js');
        $this->assertStringNotContainsString("addEventListener('focus', () => search(input.value))", $js);
        $this->assertMatchesRegularExpression("#async function openAll\(\)\s*\{\s*await search\(opts\.fetchRemote \? input\.value : ''\)#", $js);
        $this->assertStringContainsString("addEventListener('focus', openAll)", $js);

        $blade = $this->src('resources/views/admin/master-data.blade.php');
        // satuan bawaan: nama/singkatan "pcs" tanpa peduli huruf besar-kecil (data impor Excel bernama "PCS")
        $this->assertStringContainsString("String(x || '').trim().toLowerCase() === 'pcs'", $blade);
        $this->assertDoesNotMatchRegularExpression("#u\.name === 'Pcs'#", $blade);
        // isi form lewat kode wajib menyegarkan teks kotak pencarian
        $this->assertStringContainsString("['prod-category', 'prod-brand', 'prod-unit'].forEach", $blade);
        $this->assertGreaterThanOrEqual(2, substr_count($blade, 'refreshProductSelects();'));
    }

    /** Ko 8 Des (K114): kategori Paket Bundling tidak boleh basi saat Ubah/Tambah paket. */
    public function test_k114_label_kategori_paket_disegarkan_setiap_nilai_diisi_lewat_kode(): void
    {
        $blade = $this->src('resources/views/admin/master-data.blade.php');
        $this->assertMatchesRegularExpression("#getElementById\('bundle-category'\)\.value = '';\s*refreshBundleCategory\(\);#", $blade);
        $this->assertMatchesRegularExpression("#getElementById\('bundle-category'\)\.value = b\.product\?\.category_id \|\| '';\s*refreshBundleCategory\(\);#", $blade);
        $this->assertMatchesRegularExpression('#bundleCatSelect\.innerHTML = .*?refreshBundleCategory\(\);#s', $blade);
    }

    /** Ko 5 Des 16:43 "supplier bisa diketik juga" (K100b): setiap select supplier memakai kotak cari. */
    public function test_k100b_semua_select_supplier_bisa_diketik(): void
    {
        $found = 0;
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $f) {
            if (!str_ends_with($f->getFilename(), '.blade.php')) {
                continue;
            }
            preg_match_all('#<select\b[^>]*supplier[^>]*>#i', file_get_contents($f->getPathname()), $m);
            foreach ($m[0] as $tag) {
                $found++;
                $this->assertStringContainsString('data-searchable', $tag, $f->getFilename() . ': ' . substr($tag, 0, 80));
            }
        }
        $this->assertGreaterThanOrEqual(5, $found);
    }

    /** Ko 12 Des 17:xx "keranjang" (K128): daftar keranjang POS memanjang, tanpa kotak gulir kecil max-h-80. */
    public function test_k128_daftar_keranjang_pos_tanpa_tinggi_tetap(): void
    {
        $blade = $this->src('resources/views/pos-transaction.blade.php');
        $this->assertMatchesRegularExpression('#<div id="cart-items-container" class="([^"]*)"#', $blade);
        preg_match('#<div id="cart-items-container" class="([^"]*)"#', $blade, $m);
        $this->assertStringNotContainsString('max-h-', $m[1]);
        $this->assertStringNotContainsString('overflow-y-auto', $m[1]);
    }

    /** Ko 12 Des 17:01 "Server Error" simpan Paket Bundling (K128): id satuan tidak boleh di-hardcode lagi. */
    public function test_k128_bundle_tidak_memakai_base_unit_id_hardcode(): void
    {
        $this->assertDoesNotMatchRegularExpression("#'base_unit_id'\s*=>\s*1\b#", $this->src('app/Http/Controllers/Api/BundleController.php'));
        // dan tidak ada tempat lain di app/ yang menulis id satuan mati
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path())) as $f) {
            if (str_ends_with($f->getFilename(), '.php')) {
                $this->assertDoesNotMatchRegularExpression("#'base_unit_id'\s*=>\s*1\b#", file_get_contents($f->getPathname()), $f->getPathname());
            }
        }
    }

    /** Ko 11 Des (K123): form penerimaan, kolom Kode jadi Barcode, Nama lebar, tombol Supplier Baru. */
    public function test_k123_form_penerimaan_barcode_nama_lebar_dan_supplier_baru(): void
    {
        $blade = $this->src('resources/views/warehouse/receiving-create.blade.php');
        $this->assertMatchesRegularExpression('#<th[^>]*>Barcode</th>\s*<th[^>]*min-w-\[220px\][^>]*>Nama</th>#', $blade);
        $this->assertDoesNotMatchRegularExpression('#<th[^>]*>(Kode|SKU)</th>#', $blade);
        $this->assertStringContainsString('barcodeCell(', $blade);
        $this->assertStringContainsString('openNewSupplierModal()', $blade);
    }

    /** Ko 7 Des 11:39 "tanggal faktur dan tanggal barang datang" (K105a): kedua isian ada di form penerimaan. */
    public function test_k105a_form_penerimaan_punya_dua_tanggal(): void
    {
        $blade = $this->src('resources/views/warehouse/receiving-create.blade.php');
        $this->assertStringContainsString('Tanggal Faktur', $blade);
        $this->assertStringContainsString('Tanggal Barang Datang', $blade);
    }

    /** Ko 7 Des 13:31 "format tanggal dd/mm/yyyy" (K106): tidak ada tampilan tanggal gaya Inggris / mentah. */
    public function test_k106_tidak_ada_format_tanggal_non_indonesia_di_tampilan(): void
    {
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views'))) as $f) {
            if (!str_ends_with($f->getFilename(), '.blade.php')) {
                continue;
            }
            $s = file_get_contents($f->getPathname());
            // toLocaleDateString hanya untuk label bulan/hari, selalu id-ID, tidak pernah tanggal numerik penuh
            preg_match_all('#toLocaleDateString\(([^)]*)\)#', $s, $m);
            foreach ($m[1] as $args) {
                $this->assertStringContainsString("'id-ID'", $args, $f->getFilename());
                $this->assertDoesNotMatchRegularExpression('#\bday\s*:#', $args, $f->getFilename() . ' menampilkan tanggal penuh tanpa fmtTanggal');
            }
            $this->assertDoesNotMatchRegularExpression("#->format\('(d M Y|d F Y|M d, Y|m/d/Y|d-m-Y)'\)#", $s, $f->getFilename());
        }
        $this->assertStringContainsString("altFormat: 'd/m/Y'", $this->src('resources/js/date-input.js'));
        $this->assertStringContainsString("dateFormat: 'Y-m-d'", $this->src('resources/js/date-input.js'));
    }

    /** Ko 12 Des "kartu stok 12 tapi fisik 11" (K127): baris bon belum selesai berlatar kuning di kedua kartu stok. */
    public function test_k127_kartu_stok_menandai_bon_pending_kuning(): void
    {
        foreach (['resources/views/warehouse/stock-report.blade.php', 'resources/views/pos-transaction.blade.php'] as $v) {
            $this->assertMatchesRegularExpression('#is_pending \? \' style="background:\#fef9c3"#', $this->src($v), $v);
        }
    }

    /** Ko 12 Des 17:14 void barang rusak (K130): modal void punya centang Rusak yang terkirim sebagai damaged_items. */
    public function test_k130_modal_void_mengirim_damaged_items(): void
    {
        $blade = $this->src('resources/views/pos-transaction.blade.php');
        $this->assertStringContainsString('damaged_items', $blade);
        $this->assertStringContainsString('Rusak', $blade);
    }

    /** Ko 11 Des "Server Error" backup / kosongkan data (K121, K125): layar menampilkan alasan asli dari server. */
    public function test_k121_k125_layar_backup_dan_reset_menampilkan_pesan_server(): void
    {
        $backup = $this->src('resources/views/admin/backup.blade.php');
        $this->assertStringContainsString('SwalError(\'Gagal\', data.message)', $backup);
        $settings = $this->src('resources/views/admin/settings.blade.php');
        $this->assertStringContainsString("fetch('/admin/data-reset'", $settings);
        $this->assertStringContainsString("err.message || 'Gagal mengosongkan data.'", $settings);
    }

    /** Ko 5 Des 17:38 "restore manual dari file komputer" (K101a): kartu Pulihkan dari File ada di halaman backup. */
    public function test_k101a_kartu_pulihkan_dari_file_ada(): void
    {
        $backup = $this->src('resources/views/admin/backup.blade.php');
        $this->assertStringContainsString('Pulihkan dari File', $backup);
        $this->assertStringContainsString('/api/backups/restore-upload', $backup);
        $this->assertStringContainsString('PULIHKAN', $backup);
    }

    /** Ko 5 Des 18:15 paket bundling: tombol Ubah per paket + tab Bundling (K102a). */
    public function test_k102a_master_data_punya_ubah_paket_dan_tab_bundling(): void
    {
        $blade = $this->src('resources/views/admin/master-data.blade.php');
        $this->assertStringContainsString('function editBundle(', $blade);
        $this->assertStringContainsString('onclick="editBundle(${b.id})"', $blade);
        $this->assertStringContainsString("setProductType('bundle')", $blade);
    }

    /** Ko 14 Des 07:57 (K139) + K178: HET paling kiri di matriks harga + "% diskon HET" untuk Modal, "% di atas HET" (positif markup) untuk harga jual. */
    public function test_k139_het_paling_kiri_dan_kolom_persen_dari_het(): void
    {
        $blade = $this->src('resources/views/admin/master-data.blade.php');
        $het = strpos($blade, 'id="prod-het"');
        $this->assertNotFalse($het);
        foreach (['prod-t1', 'prod-t2', 'prod-t3', 'prod-t4'] as $id) {
            $this->assertLessThan(strpos($blade, 'id="' . $id . '"'), $het, "HET harus sebelum $id");
        }
        $this->assertMatchesRegularExpression('#<input type="number" id="pct-hpp" data-het-pct min="-1000" max="100" step="0.01"#', $blade);
        foreach (['pct-t1', 'pct-t2'] as $id) {
            $this->assertMatchesRegularExpression('#<input type="number" id="' . $id . '" data-het-pct min="-100" max="1000" step="0.01"#', $blade);
        }
        $this->assertStringContainsString('% diskon HET', $blade);
        $this->assertStringContainsString('% di atas HET', $blade);
        $this->assertStringContainsString('function hetPctSync()', $blade);
        $this->assertStringContainsString('1 - pr / het', $blade);
        $this->assertStringContainsString('pr / het - 1', $blade);
        $this->assertStringContainsString('Math.round(het * (1 - v / 100))', $blade);
        $this->assertStringContainsString('Math.round(het * (1 + v / 100))', $blade);
        // alat bantu saja: tanpa name (tak ikut form), payload simpan tetap sama, tanpa kolom persen di payload
        $this->assertDoesNotMatchRegularExpression('#<input[^>]*data-het-pct[^>]*\sname=#', $blade);
        $this->assertStringContainsString("het_price: document.getElementById('prod-het').value === '' ? null", $blade);
        $this->assertStringContainsString('price_tier_1: parseFloat(t1),', $blade);
        $this->assertDoesNotMatchRegularExpression('#(price_pct|het_pct|pct_)#', file_get_contents(base_path('app/Http/Controllers/Api/ProductController.php')));
    }
}
