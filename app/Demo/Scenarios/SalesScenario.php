<?php

namespace App\Demo\Scenarios;

use App\Demo\DemoContext;
use App\Demo\Scenario;
use Carbon\Carbon;

/**
 * STUB — W2 fills in setup() and day().
 *
 * SalesScenario is responsible for POS sales (cash + bank transfer,
 * all tax modes, service sales with mechanic commission).
 */
class SalesScenario implements Scenario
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
