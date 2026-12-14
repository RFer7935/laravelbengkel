<?php

namespace Tests\Feature;

use Tests\TestCase;

/** K141: teks barcode besar, tebal, gelap di semua layar (keluhan Ko 14 Des 09:12). Asersi teks-sumber. */
class K141BarcodeTebalTest extends TestCase
{
    private function src(string $rel): string
    {
        $s = file_get_contents(base_path($rel));
        $this->assertNotFalse($s, $rel);

        return $s;
    }

    public function test_kelas_barcode_text_didefinisikan_besar_tebal_gelap(): void
    {
        $css = $this->src('resources/css/app.css');
        $this->assertMatchesRegularExpression('#\.barcode-text\s*\{[^}]*font-size:\s*14px[^}]*font-weight:\s*700[^}]*color:\s*\#1e293b#', $css);
        $this->assertMatchesRegularExpression('#\.barcode-dense\s*\{[^}]*font-size:\s*13px#', $css);
    }

    public function test_layar_utama_memakai_kelas_barcode(): void
    {
        foreach ([
            'resources/views/pos-transaction.blade.php',
            'resources/views/dashboard-warehouse.blade.php',
            'resources/views/admin/master-data.blade.php',
            'resources/views/warehouse/receiving-create.blade.php',
            'resources/views/warehouse/receiving.blade.php',
            'resources/views/warehouse/stock-report.blade.php',
            'resources/views/admin/catalog.blade.php',
            'public/js/product-card.js',
            'public/js/product-picker.js',
            'public/js/stock-document.js',
        ] as $rel) {
            $this->assertStringContainsString('barcode-text', $this->src($rel), "$rel harus memakai .barcode-text");
        }
    }

    public function test_barcode_tidak_kembali_ke_font_kecil_atau_pucat(): void
    {
        $this->assertStringContainsString('<span class="barcode-text barcode-dense">\' + escHtml(p.barcode)', $this->src('resources/views/pos-transaction.blade.php'));
        $this->assertStringNotContainsString('text-[11px] text-slate-500 break-all">Barcode:', $this->src('public/js/product-card.js'));
        $this->assertStringNotContainsString('font-mono text-slate-500">${bc}', $this->src('resources/views/dashboard-warehouse.blade.php'));
    }
}
