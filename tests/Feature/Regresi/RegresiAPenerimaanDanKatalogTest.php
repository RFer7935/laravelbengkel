<?php

namespace Tests\Feature\Regresi;

use Tests\TestCase;

/**
 * Penjaga regresi keluhan Koko 16 Nov (K29, K31, K34, K35).
 * Layar tak bisa dijalankan di PHPUnit, jadi yang dijaga: markup/JS sumber yang menentukan perilaku,
 * dan bagian server sudah dijaga K29*, K31*, K34* (lihat docs/regresi-koko-a.md).
 */
class RegresiAPenerimaanDanKatalogTest extends TestCase
{
    private function sumber(string $path): string
    {
        $src = file_get_contents(resource_path('views/' . $path));
        $this->assertNotFalse($src, $path);

        return $src;
    }

    /** Koko 16 Nov: Penerimaan Bon dipisah jadi 2 halaman, daftar dulu lalu tambah bon (K29) */
    public function test_daftar_bon_dan_tambah_bon_adalah_dua_halaman_terpisah(): void
    {
        $list = $this->sumber('warehouse/receiving.blade.php');
        $create = $this->sumber('warehouse/receiving-create.blade.php');

        $this->assertStringContainsString('id="btn_tambah_bon"', $list);
        $this->assertStringNotContainsString('id="tax_mode"', $list, 'form input bon tidak boleh kembali ke halaman daftar');
        $this->assertStringNotContainsString('id="prod_search"', $list);
        $this->assertStringContainsString('id="tax_mode"', $create);
        $this->assertStringContainsString('id="prod_search"', $create);
    }

    /** Koko 16 Nov: PPN bon masuk bawaan "Non PPN" (K29 R2) */
    public function test_tambah_bon_ppn_bawaan_non(): void
    {
        $create = $this->sumber('warehouse/receiving-create.blade.php');

        $this->assertStringContainsString('<option value="non" selected>Non PPN</option>', $create);
        $this->assertStringNotContainsString('<option value="include" selected', $create);
        $this->assertStringNotContainsString('<option value="exclude" selected', $create);
    }

    /** Koko 16 Nov: Esc menutup modal detail/retur/bayar di daftar bon (K29 R4) */
    public function test_escape_menutup_modal_di_daftar_bon(): void
    {
        $list = $this->sumber('warehouse/receiving.blade.php');
        $pos = strpos($list, "e.key === 'Escape'");
        $this->assertNotFalse($pos);
        $handler = substr($list, $pos, 600);

        $this->assertStringContainsString('closeDetailModal()', $handler);
        $this->assertStringContainsString('closeReturnModal()', $handler);
        $this->assertStringContainsString('closePayModal()', $handler);
    }

    /** Koko 16 Nov: tautan "Buat item baru" hanya muncul bila pencarian kosong hasil dan belum ada produk dipilih (K34/K33-E-03) */
    public function test_tautan_buat_item_baru_hanya_saat_pencarian_kosong(): void
    {
        $create = $this->sumber('warehouse/receiving-create.blade.php');

        $this->assertStringContainsString(
            "q.length >= 2 && prodHits.length === 0 && !document.getElementById('prod_select').value",
            $create
        );
    }

    /** Koko 16 Nov: 15.000+ produk, layar tidak boleh memuat seluruh katalog sekaligus (K31, K31b) */
    public function test_layar_katalog_selalu_memanggil_server_dengan_batas_halaman_atau_pencarian(): void
    {
        $pos = $this->sumber('pos-transaction.blade.php');
        $this->assertStringContainsString('per_page: CATALOG_PAGE_SIZE', $pos);
        $this->assertStringContainsString("'/api/products?' + u", $pos);

        $master = $this->sumber('admin/master-data.blade.php');
        $this->assertStringContainsString('per_page: PRODUCT_PAGE_SIZE', $master);
        $this->assertStringContainsString('goProductPage', $master);
        $this->assertStringContainsString('ke halaman', $master);

        $opname = $this->sumber('warehouse/stock-opname.blade.php');
        $this->assertStringContainsString('per_page: OPNAME_PER_PAGE', $opname);

        $create = $this->sumber('warehouse/receiving-create.blade.php');
        $this->assertStringContainsString("'/api/warehouse/products?' + params", $create);
        $this->assertStringNotContainsString("fetch('/api/warehouse/products')", $create);
        $this->assertStringNotContainsString('fetch("/api/warehouse/products")', $create);
        $this->assertStringNotContainsString("fetch('/api/products')", $create);

        $wh = $this->sumber('dashboard-warehouse.blade.php');
        $this->assertStringNotContainsString("fetch('/api/warehouse/products')", $wh);
    }

    /** Koko 16 Nov: scan/Enter kode pemasok "004-0031 PRM" (spasi + strip) harus masuk keranjang (K35) */
    public function test_scan_kode_pemasok_berspasi_dibandingkan_utuh_dan_tidak_memicu_toast_salah(): void
    {
        $pos = $this->sumber('pos-transaction.blade.php');

        // perbandingan utuh: trim + spasi ganda dilipat + huruf kecil
        $this->assertStringContainsString(".trim().replace(/\\s+/g, ' ').toLowerCase()", $pos);
        // Enter: selalu coba cocok persis dulu; toast "tidak dikenali" hanya untuk satu token alfanumerik >= 6
        $this->assertStringContainsString('processScanResult(val, !looksLikeBarcode)', $pos);
        $this->assertStringNotContainsString('if (looksLikeBarcode)', $pos);
        // pencarian server persis untuk produk yang belum ada di halaman termuat
        $this->assertStringContainsString("fetch('/api/products?per_page=20&q=' + encodeURIComponent(code.trim()))", $pos);
    }
}
