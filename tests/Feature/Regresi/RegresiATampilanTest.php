<?php

namespace Tests\Feature\Regresi;

use Tests\TestCase;

/**
 * Penjaga statis tampilan (K65, K73, K74, K83, K88b). Keluhan murni visual tidak bisa diuji di peramban
 * dari CI; yang dijaga di sini adalah penyebab yang sudah diperbaiki (kelas/markup) agar tidak kembali.
 */
class RegresiATampilanTest extends TestCase
{
    private function sumber(string $path): string
    {
        return file_get_contents(resource_path('views/' . $path));
    }

    /** Koko 29 Nov: "jangan dropdown, langsung tampilkan item" -> kotak cari Master Data menyaring tabel, tanpa daftar saran (K65). */
    public function test_pencarian_master_data_menyaring_tabel_tanpa_dropdown(): void
    {
        $md = $this->sumber('admin/master-data.blade.php');
        $this->assertStringNotContainsString('product-search-dropdown', $md);
        $this->assertStringContainsString('setTimeout(run, 300)', $md); // debounce lalu muat ulang tabel
        $this->assertStringContainsString('Cari nama, SKU, barcode, keterangan, kata kunci...', $md);
        $this->assertStringContainsString('Ketik untuk menyaring tabel langsung', $md);
    }

    /** Koko 29 Nov: pencarian cepat dasbor gudang juga daftar langsung, bukan dropdown (K65). */
    public function test_dasbor_gudang_tanpa_dropdown_saran(): void
    {
        $this->assertStringNotContainsString('product-search-dropdown', $this->sumber('dashboard-warehouse.blade.php'));
    }

    /** Koko 29 Nov: opname "dibuat 1 digit saja" -> halaman opname membulatkan fisik ke bilangan bulat sebelum kirim (K65). */
    public function test_opname_membulatkan_fisik_ke_bilangan_bulat(): void
    {
        $html = $this->sumber('warehouse/stock-opname.blade.php');
        $this->assertStringContainsString("Math.round(parseFloat(String(it.actual_stock).replace(',', '.')) || 0)", $html);
    }

    /** Koko 30 Nov: "Harga Modal, HET, Harga Jual berderet, jangan digabung" -> tiga label terpisah di kartu produk bersama (K74). */
    public function test_kartu_produk_menampilkan_tiga_harga_terpisah(): void
    {
        $js = file_get_contents(public_path('js/product-card.js'));
        foreach (['>Harga Modal<', '>HET<', '>Harga Jual<'] as $label) {
            $this->assertStringContainsString($label, $js);
        }
        // tabel Master Data: kolom sendiri-sendiri
        $md = $this->sumber('admin/master-data.blade.php');
        foreach (['Harga Modal', 'HET', 'Harga Jual'] as $th) {
            $this->assertStringContainsString($th, $md);
        }
    }

    /** Koko 30 Nov: nama produk di kartu terpotong -> nama memakai break-words, bukan truncate (K74 revisi). */
    public function test_nama_produk_di_kartu_tidak_dipotong(): void
    {
        $js = file_get_contents(public_path('js/product-card.js'));
        $this->assertStringContainsString('text-sm font-bold text-slate-800 break-words">${esc(o.name)}', $js);
        $this->assertStringNotContainsString('text-slate-800 truncate">${esc(o.name)}', $js);
    }

    /** Koko 30 Nov (video HP miring): pilih peran terpotong -> halaman bisa digulir dan punya varian layar pendek (K73). */
    public function test_halaman_pilih_peran_dan_login_bisa_digulir_di_hp_miring(): void
    {
        $this->assertStringContainsString('@custom-variant land (@media (orientation: landscape) and (max-height: 500px));', file_get_contents(resource_path('css/app.css')));
        $role = $this->sumber('choose-role.blade.php');
        $this->assertMatchesRegularExpression('/<body class="[^"]*overflow-y-auto[^"]*"/', $role);
        $this->assertDoesNotMatchRegularExpression('/<body class="[^"]*(overflow-hidden|items-center)[^"]*"/', $role); // penyebab kartu terpotong
        $this->assertStringContainsString('land:grid-cols-2', $role);
        $this->assertStringContainsString('land:', $this->sumber('login.blade.php'));
    }

    /** Koko 30 Nov: tombol menu menutupi isi / sidebar di HP -> isi mulai di bawah tombol menu pada keempat sidebar (K83). */
    public function test_sidebar_menyisakan_ruang_untuk_tombol_menu_di_hp(): void
    {
        foreach (['admin', 'cashier', 'warehouse', 'pegawai'] as $role) {
            $html = $this->sumber("partials/sidebar-$role.blade.php");
            $this->assertStringContainsString('main { margin-top: 3rem; }', $html, $role);
            $this->assertStringContainsString('main { margin-top: 2.5rem; }', $html, $role);
        }
    }

    /** Koko 30 Nov: notifikasi menutupi tombol di HP -> posisi toast dipilih per layar (K83). */
    public function test_toast_memilih_posisi_per_layar(): void
    {
        $js = $this->sumber('partials/footer-scripts.blade.php');
        $this->assertStringContainsString('window.toastPosition = function()', $js);
        $this->assertStringContainsString('position: window.toastPosition()', $js);
    }

    /** Koko 30 Nov: dialog Item Baru di HP miring terpotong -> dialog punya tinggi maksimum dan bisa digulir (K88b). */
    public function test_dialog_item_baru_muat_di_hp_miring(): void
    {
        $html = $this->sumber('warehouse/receiving-create.blade.php');
        $this->assertStringContainsString("customClass: { popup: 'swal-newitem' }", $html);
        $this->assertStringContainsString('.swal-newitem { padding: .5rem .75rem; max-height: calc(100dvh - 1rem);', $html);
    }

    /** Koko 30 Nov: bilah petunjuk kasir tidak boleh muncul di HP/layar pendek (K83/K86). */
    public function test_bilah_petunjuk_kasir_disembunyikan_di_hp(): void
    {
        $html = $this->sumber('pos-transaction.blade.php');
        $this->assertStringContainsString('id="pos-hint-bar" class="max-lg:hidden land:hidden', $html);
        $this->assertStringNotContainsString('id="pos-hint-bar" class="lg:sticky', $html); // dulu menutupi kolom diskon/pelanggan (K86)
    }
}
