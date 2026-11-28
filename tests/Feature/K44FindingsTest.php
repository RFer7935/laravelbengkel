<?php

namespace Tests\Feature;

use Tests\TestCase;

class K44FindingsTest extends TestCase
{
    public function test_receipt_amounts_never_wrap_and_qty_is_formatted(): void
    {
        $html = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString('td + td, .rec-nw { white-space: nowrap;', $html);
        $this->assertStringContainsString('function fmtQty(', $html);
        $this->assertStringContainsString('${fmtQty(item.quantity)} x', $html);
        $this->assertStringContainsString('${fmtQty(item.qty)} x', $html);
        $this->assertStringNotContainsString('} Pcs x ${formatRp', $html);
    }

    public function test_receipt_simulation_follows_paper_and_footer_wraps(): void
    {
        $html = file_get_contents(resource_path('views/pos-transaction.blade.php'));
        $this->assertStringContainsString('id="receipt-sim-ticket"', $html);
        $this->assertStringContainsString("getElementById('receipt-sim-ticket')", $html);
        $this->assertStringContainsString("receiptPaper() === '58' ? '58mm' : '80mm'", $html);
        $this->assertStringContainsString('bg-slate-50 flex flex-wrap justify-between gap-2', $html);
    }
}
