<?php

namespace Tests;

use Database\Seeders\ChartOfAccountsPdfSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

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

        // Seed roles and permissions for access control tests.
        // Guard: unit tests may not have these tables, skip seeders if missing.
        if (Schema::hasTable('roles') && Schema::hasTable('permissions')) {
            (new RoleSeeder())->run();
            (new PermissionSeeder())->run();
        }
    }
}
