<?php

namespace Tests\Feature\Regresi;

use Tests\TestCase;

/**
 * Penjaga regresi keluhan Koko (K92 ... K99) yang murni tampilan: dijaga lewat pemeriksaan sumber blade/JS
 * karena tidak ada peramban di CI. Tes ini gagal bila bagian yang pernah dikeluhkan hilang lagi.
 */
class RegresiAUiStatisTest extends TestCase
{
    private function sumber(string $path): string
    {
        return file_get_contents(resource_path('views/' . $path));
    }

    /** Ko 1 Des: sapaan "Selamat datang, Budi" tidak boleh kembali, cukup "Selamat datang" tanpa nama (K92f) */
    public function test_choose_role_menyapa_tanpa_nama(): void
    {
        $src = $this->sumber('choose-role.blade.php');
        $this->assertStringNotContainsString('Budi', $src);
        $this->assertMatchesRegularExpression('/Selamat datang\s*<\/h1>/', $src);
    }

    /** Ko 1 Des: baris keranjang tanpa tulisan "@Rp ...", diganti dua kolom Harga Satuan (bisa diubah) | Total (K92a) */
    public function test_keranjang_kasir_dua_kolom_harga_tanpa_tulisan_at_rp(): void
    {
        $src = $this->sumber('pos-transaction.blade.php');
        $this->assertStringNotContainsString('@Rp', $src);
        $this->assertStringContainsString('Harga Satuan', $src);
        $this->assertStringContainsString('data-cart-price=', $src);
        $this->assertStringContainsString('oninput="updateItemPrice(', $src);
    }

    /** Ko 1 Des: bon di layar punya 7 kolom Gambar|No|Barcode|Nama barang|QTY|Harga Satuan|Total (K92a) */
    public function test_bon_layar_tujuh_kolom(): void
    {
        $src = $this->sumber('pos-transaction.blade.php');
        $this->assertStringContainsString(
            "th('Gambar')",
            $src
        );
        $pos = fn (string $needle) => strpos($src, $needle);
        $urut = [
            "th('Gambar')", "th('No')", "th('Barcode')", "th('Nama barang')", "th('QTY', 1)", "th('Harga Satuan', 1)", "th('Total', 1)",
        ];
        $last = -1;
        foreach ($urut as $kolom) {
            $at = $pos($kolom);
            $this->assertNotFalse($at, "Kolom bon hilang: $kolom");
            $this->assertGreaterThan($last, $at, "Urutan kolom bon salah di: $kolom");
            $last = $at;
        }
        // pratinjau sebelum simpan dan Preview Nota riwayat sama-sama memakai tabel 7 kolom
        $this->assertGreaterThanOrEqual(2, substr_count($src, 'screenBonTable('));
    }

    /** Ko 3 Des: kartu produk kasir punya tombol Detail, Riwayat, Kartu Stok (K96b) */
    public function test_kartu_produk_kasir_punya_tombol_detail_riwayat_kartu_stok(): void
    {
        $src = $this->sumber('pos-transaction.blade.php');
        foreach (['openPosDetail', 'openPosRiwayat', 'openPosKartuStok'] as $fn) {
            $this->assertStringContainsString("'$fn'", $src, $fn);
        }
        // dipasang di kartu grid DAN baris daftar
        $this->assertGreaterThanOrEqual(2, substr_count($src, 'catalogActionsHtml('));
        $this->assertStringContainsString('/api/pos/stock-card', $src);
        $this->assertTrue(
            collect(app('router')->getRoutes()->getRoutes())->contains(fn ($r) => $r->uri() === 'api/pos/stock-card'),
            'Rute kartu stok untuk kasir hilang'
        );
    }

    /** Ko 3 Des: keterangan "1 DUS = 12 PCS" hanya di keranjang, tidak tercetak di bon (K96b) */
    public function test_label_qty_bon_tanpa_keterangan_isi_kemasan(): void
    {
        $src = $this->sumber('pos-transaction.blade.php');
        $this->assertSame(1, preg_match('/function saleItemQtyLabel\(item\) \{.*?\n        \}/s', $src, $a));
        $this->assertSame(1, preg_match('/function cartQtyLabel\(item\) \{[^\n]*\}/', $src, $b));
        foreach ([$a[0], $b[0]] as $body) {
            $this->assertStringNotContainsString(' = ', $body, 'Label qty bon tidak boleh memuat keterangan isi kemasan');
        }
        $this->assertStringContainsString('cartUnitHint(', $src); // hint tetap ada di keranjang
    }

    /** Ko 3 Des: angka uang memakai titik ribuan di semua modul (K96b, K96d) */
    public function test_form_ux_dimuat_global_dan_kolom_uang_utama_memakai_data_rupiah(): void
    {
        $head = $this->sumber('partials/head.blade.php');
        $this->assertStringContainsString('js/form-ux.js', $head);

        $js = file_get_contents(public_path('js/form-ux.js'));
        $this->assertStringContainsString('input[data-rupiah]', $js);
        $this->assertStringContainsString("'formdata'", $js); // kirim angka polos, bukan "100.000"

        $this->assertGreaterThanOrEqual(5, substr_count($this->sumber('pos-transaction.blade.php'), 'data-rupiah'));
        foreach (['prod-buy-price', 'prod-t1', 'prod-het'] as $id) {
            $this->assertMatchesRegularExpression('/<input[^>]*data-rupiah[^>]*id="' . $id . '"/', $this->sumber('admin/master-data.blade.php'), $id);
        }
        $this->assertStringContainsString('data-rupiah', $this->sumber('admin/setoran.blade.php'));
    }

    /** Ko 3 Des: pilihan di sistem jangan dropdown (menutupi layar, nama terpotong): ketik lalu daftar turun (K96a, K96d) */
    public function test_pilihan_panjang_di_gudang_diketik_bukan_dropdown_biasa(): void
    {
        $js = file_get_contents(public_path('js/form-ux.js'));
        $this->assertStringContainsString('select[data-searchable]', $js);
        $this->assertStringContainsString('white-space:normal', $js);   // nama panjang membungkus, tidak terpotong
        $this->assertStringContainsString('overflow-y:auto', $js);      // daftar scroll di dalam dirinya
        $this->assertStringContainsString('position:fixed', $js);

        $dash = $this->sumber('dashboard-warehouse.blade.php');
        $this->assertStringContainsString('js/product-picker.js', $dash); // item masuk/keluar (dokumen): kotak cari, bukan <select> produk
        $this->assertStringNotContainsString('<select id="mv-product"', $dash);

        foreach (['dashboard-warehouse.blade.php', 'warehouse/stock-opname.blade.php', 'warehouse/stock-report.blade.php', 'admin/catalog.blade.php'] as $blade) {
            preg_match_all('/<select[^>]*id="[^"]*(?:warehouse|supplier|entity|category|brand)[^"]*"[^>]*>/', $this->sumber($blade), $m);
            foreach ($m[0] as $tag) {
                $this->assertStringContainsString('data-searchable', $tag, "$blade: pilihan panjang kembali jadi dropdown biasa: $tag");
            }
        }
    }

    /** Ko 3 Des: semua foto unggahan dikompres maks 5 MB; tidak boleh ada jalur simpan berkas mentah (K96d) */
    public function test_semua_jalur_unggah_foto_lewat_image_upload_service(): void
    {
        $rii = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path('Http/Controllers')));
        foreach ($rii as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $this->assertDoesNotMatchRegularExpression(
                '/->(store|storeAs|storePublicly|storePubliclyAs|move)\(/',
                file_get_contents($file->getPathname()),
                $file->getFilename() . ' menyimpan berkas mentah tanpa kompres'
            );
        }
        // jalur foto yang pernah dipetakan K96d memang memakai layanan kompres
        foreach ([
            'Http/Controllers/Api/ProductController.php',
            'Http/Controllers/Api/RackLocationController.php',
            'Http/Controllers/Api/ExpenseController.php',
            'Http/Controllers/ReceivingEditController.php',
            'Http/Controllers/WarehouseController.php',
        ] as $rel) {
            $this->assertStringContainsString('ImageUploadService::uploadAsWebp', file_get_contents(app_path($rel)), $rel);
        }
    }
}
