<?php

namespace App\Demo;

use Carbon\Carbon;

/**
 * Interface implemented by every demo-data scenario.
 *
 * A scenario is a self-contained unit that:
 *  - setup():  called ONCE before the day loop, to seed master data.
 *  - day():    called at the start of EACH day inside the day loop.
 */
interface Scenario
{
    /**
     * Run once before the day loop. Create master data, etc.
     */
    public function setup(DemoContext $ctx): void;

    /**
     * Run once per day. $date is the frozen "current" day.
     */
    public function day(Carbon $date, DemoContext $ctx): void;
}
