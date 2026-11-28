<?php

namespace Tests\Feature;

use Tests\TestCase;

class K40RackCleanupTest extends TestCase
{
    public function test_dashboard_has_no_move_rack_or_rack_history(): void
    {
        $html = file_get_contents(resource_path('views/dashboard-warehouse.blade.php'));
        $this->assertStringNotContainsString('move_rack', $html);
        $this->assertStringNotContainsString('Perpindahan Rak', $html);
        $this->assertStringNotContainsString('rack-history', $html);
        $this->assertStringNotContainsString('p.rack_code', $html);
        $this->assertStringContainsString('activeRack(p)', $html);
    }

    public function test_receiving_payload_sends_no_rack(): void
    {
        $html = file_get_contents(resource_path('views/warehouse/receiving-create.blade.php'));
        $this->assertStringNotContainsString('rack_location_id: item.rakId', $html);
    }
}
