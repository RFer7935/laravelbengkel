<?php

namespace App\Demo\Scenarios;

use App\Demo\DemoContext;
use App\Demo\Scenario;
use Carbon\Carbon;

/**
 * STUB — W2 fills in setup() and day().
 *
 * InventoryScenario is responsible for stock opnames, transfers between
 * warehouses, and any other pure inventory movements.
 */
class InventoryScenario implements Scenario
{
    public function setup(DemoContext $ctx): void
    {
        // Intentionally empty — filled by W2.
    }

    public function day(Carbon $date, DemoContext $ctx): void
    {
        // Intentionally empty — filled by W2.
    }
}
