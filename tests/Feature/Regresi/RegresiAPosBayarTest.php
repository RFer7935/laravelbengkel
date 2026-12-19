<?php

namespace Tests\Feature\Regresi;

use Tests\TestCase;

/**
 * Penjaga statis layar kasir (K56, K57, K59, K60). Perilaku server untuk Lunas/Pending/QRIS sudah dijaga
 * K56PendingPaymentTest; di sini yang dijaga: tampilan yang dikeluhkan Koko tidak kembali ke kondisi lama.
 */
class RegresiAPosBayarTest extends TestCase
{
    private function pos(): string
    {
        return file_get_contents(resource_path('views/pos-transaction.blade.php'));
    }

    /** Koko 29 Nov [c] + K178: pilihan pajak bawaan adalah defaultTaxMode ("none" saat admin tidak mengubahnya), bukan "exclude". */
    public function test_pajak_bawaan_tanpa_pajak(): void
    {
        $html = $this->pos();
        $this->assertStringContainsString('<option value="none" selected>Tanpa Pajak</option>', $html);
        $this->assertStringContainsString('let defaultTaxMode = "none";', $html);
        $this->assertStringContainsString('let taxMode = "none";', $html);
        // tab/keranjang baru dan reset keranjang mulai dari defaultTaxMode ("none"), tidak pernah "exclude"
        $this->assertStringContainsString('taxMode: defaultTaxMode', $html);
        $this->assertStringNotContainsString('taxMode: "exclude"', $html);
        $this->assertStringNotContainsString('<option value="exclude" selected>', $html);
    }

    /** Koko 29 Nov [h]: tombol QRIS harus aktif dan tidak bertuliskan belum didukung (K56). */
    public function test_qris_aktif_di_kasir(): void
    {
        $html = $this->pos();
        $this->assertStringContainsString("id=\"pay-qris\" onclick=\"setPaymentMethod('QRIS')\"", $html);
        $this->assertStringNotContainsString('QRIS belum didukung', $html);
        $this->assertStringNotContainsString('QRIS belum aktif', $html);
        $this->assertStringContainsString("const methods = ['Tunai', 'QRIS', 'Debit', 'Kredit'];", $html);
    }

    /** Koko 29 Nov [j]: pilihan Lunas/Pending di jendela pembayaran dan tab "Bon Pending" di Riwayat Penjualan (K56). */
    public function test_ada_pilihan_lunas_pending_dan_tab_bon_pending(): void
    {
        $html = $this->pos();
        $this->assertStringContainsString("setReceiptBon('pending')", $html);
        $this->assertStringContainsString('id="rec-btn-pending"', $html);
        $this->assertStringContainsString('id="hist-tab-pending"', $html);
        $this->assertStringContainsString('>Bon Pending</button>', $html);
        $this->assertStringContainsString('id="pending-bon-section"', $html);
        $this->assertStringContainsString('function loadPendingBons()', $html);
        $this->assertStringContainsString('openPendingPay(', $html); // tombol Lunasi di tab itu
    }

    /** Koko 29 Nov [i] + K60: struk bon belum lunas menampilkan Dibayar dan Kurang, di struk baru maupun cetak ulang (K60). */
    public function test_struk_bon_belum_lunas_menampilkan_dibayar_dan_kurang(): void
    {
        $html = $this->pos();
        $this->assertGreaterThanOrEqual(2, substr_count($html, '<td>Dibayar</td>'));
        $this->assertGreaterThanOrEqual(2, substr_count($html, '<td>Kurang</td>'));
        $this->assertStringContainsString('sale.outstanding', $html); // sisa dari server, bukan hitung ulang
    }

    /** Koko 29 Nov [i]: struk 58 mm terpotong -> lebar kertas, lebar isi dan margin diambil dari pengaturan, bukan angka tetap (K57). */
    public function test_cetak_struk_memakai_pengaturan_kertas(): void
    {
        $html = $this->pos();
        $this->assertStringContainsString('@page { size: ${c.paper_width}mm auto; margin: 0 }', $html);
        $this->assertStringContainsString('width: ${c.content_width}mm', $html);
        $this->assertStringContainsString('${c.margin_left}mm', $html);
        $this->assertStringContainsString('overflow-wrap: anywhere', $html); // nominal/teks panjang dibungkus, tidak terpotong
    }

    /** Koko 29 Nov [i]: pengaturan struk (lebar kertas, teks atas bon, cetak uji) ada di Pengaturan (K57). */
    public function test_pengaturan_struk_bisa_diedit_dan_cetak_uji(): void
    {
        $html = file_get_contents(resource_path('views/admin/settings.blade.php'));
        foreach (['rc-line1', 'rc-footer'] as $id) {
            $this->assertStringContainsString('id="' . $id . '"', $html);
        }
        $this->assertStringContainsString("'paper_width', 'content_width', 'margin_left', 'margin_right', 'font_size', 'shop_name', 'address', 'phone', 'line1', 'line2', 'footer'", $html);
        $this->assertStringContainsString('printReceiptTest()', $html);
    }

    /** Temuan E2E K53 T1: daftar montir diambil dari data pegawai (posContext), bukan absensi hari ini yang kosong (K59). */
    public function test_montir_pos_dari_data_pegawai_bukan_absensi(): void
    {
        $html = $this->pos();
        $this->assertStringNotContainsString("fetch('/api/attendances?date=' + localToday())", $html);
        $this->assertStringContainsString('ctx.mechanics', $html);
        $this->assertStringContainsString('Belum ada montir terdaftar', $html); // pesan jelas, bukan diam
    }

    /** Temuan E2E K53 T4: baris jasa tidak punya pilihan "Rusak" saat void/retur (K59). */
    public function test_jasa_tanpa_opsi_rusak_saat_void(): void
    {
        $this->assertStringContainsString("item.product?.product_type === 'service' ? ''", $this->pos());
    }
}
