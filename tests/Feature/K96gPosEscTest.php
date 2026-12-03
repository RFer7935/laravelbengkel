<?php

namespace Tests\Feature;

use Tests\TestCase;

class K96gPosEscTest extends TestCase
{
    public function test_esc_tidak_ditelan_tombol_kartu_dan_ditangani_di_fase_capture(): void
    {
        $src = file_get_contents(resource_path('views/pos-transaction.blade.php'));

        // Tombol Detail/Riwayat/Kartu Stok hanya boleh menelan tombol selain Escape.
        $this->assertStringNotContainsString('onkeydown="event.stopPropagation()"', $src);
        $this->assertStringContainsString("if(event.key!=='Escape')event.stopPropagation()", $src);
        // Esc didaftarkan di window fase capture; fokus dipindah ke modal produk.
        $this->assertMatchesRegularExpression("/window\.addEventListener\('keydown',[\s\S]*?closeOpenModal\(\)[\s\S]*?\},\s*true\)/", $src);
        $this->assertStringContainsString("getElementById('ppm-close').focus()", $src);
    }
}
