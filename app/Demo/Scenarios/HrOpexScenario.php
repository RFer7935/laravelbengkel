<?php

namespace App\Demo\Scenarios;

use App\Demo\DemoContext;
use App\Demo\Scenario;
use Carbon\Carbon;

/**
 * STUB — W3 fills in setup() and day().
 *
 * HrOpexScenario is responsible for opex expenses, kasbons, employee
 * debts, attendance, payroll, and commission payouts.
 */
class HrOpexScenario implements Scenario
{
    public function setup(DemoContext $ctx): void
    {
        // Intentionally empty — filled by W3.
    }

    public function day(Carbon $date, DemoContext $ctx): void
    {
        // Intentionally empty — filled by W3.
    }
}
