<?php

namespace Tests\Feature;

use Tests\TestCase;

/** K117b: HET hanya tampil di keranjang kasir, tidak di nota/pratinjau nota (pembeli tidak boleh melihatnya). */
class K117bNotaTanpaHetTest extends TestCase
{
    public function test_receipt_builder_does_not_print_het(): void
    {
        $src = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $start = strpos($src, 'buildSaleReceiptHtml');
        $this->assertNotFalse($start);
        $end = strpos($src, "\n        function ", $start + 30) ?: strlen($src);
        $body = substr($src, $start, $end - $start);
        $this->assertStringNotContainsStringIgnoringCase('het', $body);
    }
}
