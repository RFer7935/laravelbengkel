<?php

namespace Tests;

use Database\Seeders\ChartOfAccountsPdfSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Seed chart of accounts (COA) for all sale-related tests.
        // COA is required because journal entries (JournalService) are now
        // created inside sale transactions since v2. If a required account
        // code is missing, the sale transaction rolls back with a 500 error.
        // Seeding cost ~0.2 seconds - acceptable for test suite integrity.
        $seeder = new ChartOfAccountsPdfSeeder();
        $seeder->run();
    }
}
