<?php

namespace App\Demo\Scenarios;

use App\Demo\DemoContext;
use App\Demo\Scenario;
use App\Services\JournalService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Scenario: Owner capital deposit on the first day.
 *
 * Posting (per contract — owner decision):
 *   Dr  1-1110 KAS KECIL   (small: 20,000,000 | large: 25,000,000)
 *   Dr  1-1120 BANK BCA    (small: 30,000,000 | large: 175,000,000)
 *       Cr  3-1000 MODAL   (total of the two debits)
 *
 * Uses JournalService::createEntry directly — no UI exists for capital deposits.
 * Account 3-9000 (historical balancing) is NEVER touched.
 */
class CapitalScenario implements Scenario
{
    public function setup(DemoContext $ctx): void
    {
        // Intentionally empty — capital deposit happens in day() on 2026-07-01.
    }

    public function day(Carbon $date, DemoContext $ctx): void
    {
        // Only act on the first day (2026-07-01).
        if ($date->format('Y-m-d') !== '2026-07-01') {
            return;
        }

        // Idempotency: skip if capital already deposited.
        if (DB::table('journal_entries')
            ->where('reference_type', 'capital_deposit')
            ->exists()) {
            return;
        }

        if ($ctx->scale === 'small') {
            $cash  = 20_000_000;
            $bank  = 30_000_000;
        } else {
            $cash  = 25_000_000;
            $bank  = 175_000_000;
        }

        $total = $cash + $bank;

        $adminId = DB::table('users')
            ->where('username', 'admin_bengkel')
            ->value('id');

        $entityId = DB::table('entities')->value('id');

        /** @var JournalService $journalService */
        $journalService = app(JournalService::class);

        $entry = [
            'entity_id'      => $entityId,
            'reference_type' => 'capital_deposit',
            'reference_id'   => 1,
            'entry_date'     => $date->format('Y-m-d'),
            'posting_period' => $date->format('Y-m'),
            'description'    => 'Setoran modal awal pemilik',
            'created_by'     => $adminId,
        ];

        $lines = [
            [
                'account_code' => '1-1110', // KAS KECIL
                'debit'        => (float) $cash,
                'credit'       => 0,
                'memo'         => 'Setoran kas kecil modal awal',
                'sort_order'   => 1,
            ],
            [
                'account_code' => '1-1120', // BANK BCA
                'debit'        => (float) $bank,
                'credit'       => 0,
                'memo'         => 'Setoran bank modal awal',
                'sort_order'   => 2,
            ],
            [
                'account_code' => '3-1000', // MODAL
                'debit'        => 0,
                'credit'       => (float) $total,
                'memo'         => 'Modal disetor pemilik',
                'sort_order'   => 3,
            ],
        ];

        $journalService->createEntry($entry, $lines);
    }
}
