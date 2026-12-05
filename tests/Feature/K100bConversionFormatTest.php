<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * K100b: faktor konversi (decimal 15,6 di DB, "3.000000" dari API) tampil tanpa nol sia-sia: 3, bukan 3,00000.
 * Presisi simpanan tidak diubah; hanya format tampilan di klien (uji teks sumber karena logikanya JS di blade).
 */
class K100bConversionFormatTest extends TestCase
{
    private function src(string $rel): string
    {
        return file_get_contents(resource_path('views/' . $rel));
    }

    public function test_product_form_conversion_row_uses_trimmed_number(): void
    {
        $s = $this->src('admin/master-data.blade.php');
        $this->assertStringContainsString("Number(factor)", $s);
        $this->assertStringNotContainsString('value="${factor ?? \'\'}"', $s);
    }

    public function test_receiving_conversion_result_uses_indonesian_trimmed_format(): void
    {
        $s = $this->src('warehouse/receiving-create.blade.php');
        $this->assertStringContainsString("function fmtQtyId(n)", $s);
        $this->assertStringContainsString("maximumFractionDigits: 4", $s);
        $this->assertStringContainsString("fmtQtyId(qty) + ' ' + unitLabel + ' = ' + fmtQtyId(baseQty)", $s);
        $this->assertStringContainsString("'= ' + fmtQtyId(item.conversionQty)", $s);
    }

    public function test_pos_unit_hint_already_trims_decimals(): void
    {
        $s = $this->src('pos-transaction.blade.php');
        $this->assertStringContainsString("function fmtQty(q) { return Number(q).toLocaleString('id-ID', { maximumFractionDigits: 4 }); }", $s);
        $this->assertStringContainsString('= ${fmtQty(u.factor)}', $s);
    }

    public function test_stored_precision_is_unchanged(): void
    {
        $m = file_get_contents(base_path('database/migrations/2026_08_29_000001_create_product_unit_conversions_table.php'));
        $this->assertStringContainsString("decimal('conversion_factor', 15, 6)", $m);
    }
}
