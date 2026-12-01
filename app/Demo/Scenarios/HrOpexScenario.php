<?php

namespace App\Demo\Scenarios;

use App\Demo\DemoContext;
use App\Demo\Scenario;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Scenario: HR + OPEX — attendance, kasbon/debt, expenses, payroll.
 *
 * (a) Attendance: every Monday–Saturday one bulk for ALL active employees
 *     as 'kasir' (~92% Hadir, rest Izin/Sakit/Alfa).
 * (b) Kasbon: ±8 large (100k–750k) requested+approved spread over run,
 *     ~1 rejected. Debt: one 1,500,000 created on 2026-07-20 with monthly
 *     deduction. Small: 1 kasbon approved.
 * (c) OPEX: ±60 expenses large (±4+1 small), ONLY CATEGORY_ACCOUNT
 *     categories, created as kasir, approved by admin; ±3 rejected (small: 1).
 *     Never approve if cash(1-1110) − 2M does not cover it.
 *     Categories: Utilitas (listrik/air/internet), Alat Tulis, Kebersihan,
 *     Konsumsi, Lainnya (transport/small repairs only). NO rent/sewa, NO
 *     Suku Cadang Urgent.
 * (d) Payroll: July paid 2026-08-02, August paid 2026-09-02, every active
 *     employee (preview then store). September NOT paid. Small: no payroll.
 *     Never pay if account would go negative.
 */
class HrOpexScenario implements Scenario
{
    private int $kasbonTarget;
    private int $kasbonMade = 0;
    private bool $kasbonRejected = false;
    private bool $debtMade = false;

    private int $expenseTarget;
    private int $expenseMade = 0;
    private int $expenseRejected = 0;

    private array $payrollDone = [];

    public function setup(DemoContext $ctx): void
    {
        $this->kasbonTarget = $ctx->scale === 'small' ? 1 : 8;
        $this->expenseTarget = $ctx->scale === 'small' ? 4 : 60;
    }

    public function day(Carbon $date, DemoContext $ctx): void
    {
        $this->attendance($date, $ctx);

        $d = $date->format('Y-m-d');

        // Employee debt on 2026-07-20 (large only)
        if ($ctx->scale !== 'small' && ! $this->debtMade && $d === '2026-07-20') {
            $this->makeDebt($date, $ctx);
        }

        // Small run is only 10 days: attempt every weekday until the target is met
        // so approved kasbon/expense never depends on a lucky roll (mt_rand still
        // consumed, large-run data unchanged).
        $small = $ctx->scale === 'small';

        // Kasbons spread over run
        if ($this->kasbonMade < $this->kasbonTarget && $date->isWeekday() && mt_rand(1, 100) <= ($small ? 100 : 15)) {
            $this->makeKasbon($date, $ctx);
        }
        if ($ctx->scale !== 'small' && ! $this->kasbonRejected && $d >= '2026-08-10' && mt_rand(1, 100) <= 10) {
            $this->rejectKasbon($date, $ctx);
        }

        // OPEX: Utilities (listrik/air/internet) around the 5th of each month
        if (in_array($date->day, [4, 5, 6], true) && $ctx->scale !== 'small') {
            $this->makeUtilities($date, $ctx);
        }

        // Other expenses throughout
        if ($this->expenseMade < $this->expenseTarget && $date->isWeekday()) {
            if (mt_rand(1, 100) <= ($small ? 100 : 65)) {
                $this->makeExpense($date, $ctx);
            }
        }
        $rejectTarget = $ctx->scale === 'small' ? 1 : 3;
        if ($this->expenseRejected < $rejectTarget && $date->isWeekday() && mt_rand(1, 100) <= 5) {
            $this->rejectExpense($date, $ctx);
        }

        // Payroll: July on 2026-08-02, August on 2026-09-02 (large only)
        if ($ctx->scale !== 'small') {
            if ($d === '2026-08-02') {
                $this->payMonth($date, $ctx, '2026-07');
            }
            if ($d === '2026-09-02') {
                $this->payMonth($date, $ctx, '2026-08');
            }
        }
    }

    // — Attendance —

    private function attendance(Carbon $date, DemoContext $ctx): void
    {
        if ($date->isSunday()) {
            return;
        }
        $employees = DB::table('employees')->where('is_active', true)->pluck('id');
        if ($employees->isEmpty()) {
            return;
        }
        $ctx->as('kasir');
        $ctx->at('07:' . str_pad((string) mt_rand(10, 50), 2, '0', STR_PAD_LEFT));
        $records = [];
        foreach ($employees as $id) {
            $r = mt_rand(1, 100);
            if ($r <= 92) {
                $status = 'Hadir';
            } elseif ($r <= 95) {
                $status = 'Izin';
            } elseif ($r <= 98) {
                $status = 'Sakit';
            } else {
                $status = 'Alfa';
            }
            $records[] = ['employee_id' => $id, 'status' => $status];
        }
        $ctx->post('/attendances/bulk', ['date' => $date->format('Y-m-d'), 'records' => $records]);
    }

    // — Kasbon + debt —

    private function activeEmployeeIds(): array
    {
        return DB::table('employees')->where('is_active', true)->pluck('id')->toArray();
    }

    private function makeKasbon(Carbon $date, DemoContext $ctx): void
    {
        $ids = $this->activeEmployeeIds();
        if (empty($ids)) {
            return;
        }
        $amount = $ctx->scale === 'small' ? mt_rand(100, 300) * 1000 : mt_rand(100, 750) * 1000;
        $ctx->as('kasir');
        $ctx->at('10:' . str_pad((string) mt_rand(0, 59), 2, '0', STR_PAD_LEFT));
        $resp = $ctx->post('/kasbons', [
            'employee_id' => $ids[mt_rand(0, count($ids) - 1)],
            'amount' => $amount,
            'reason' => 'Kebutuhan mendesak',
        ]);
        $id = $resp['id'] ?? $resp['data']['id'] ?? null;
        if ($id) {
            if ($this->cashBalance() - 2_000_000 < (float) $amount) {
                return;
            }
            $ctx->as('admin');
            $ctx->post("/kasbons/{$id}/approve");
            $this->kasbonMade++;
        }
    }

    private function rejectKasbon(Carbon $date, DemoContext $ctx): void
    {
        $ids = $this->activeEmployeeIds();
        if (empty($ids)) {
            return;
        }
        $ctx->as('kasir');
        $ctx->at('11:' . str_pad((string) mt_rand(0, 59), 2, '0', STR_PAD_LEFT));
        $resp = $ctx->post('/kasbons', [
            'employee_id' => $ids[mt_rand(0, count($ids) - 1)],
            'amount' => mt_rand(200, 500) * 1000,
            'reason' => 'Ditolak contoh',
        ]);
        $id = $resp['id'] ?? $resp['data']['id'] ?? null;
        if ($id) {
            $ctx->as('admin');
            $ctx->post("/kasbons/{$id}/reject");
            $this->kasbonRejected = true;
        }
    }

    private function makeDebt(Carbon $date, DemoContext $ctx): void
    {
        $ids = $this->activeEmployeeIds();
        if (empty($ids)) {
            return;
        }
        $total = 1500000;
        if ($this->cashBalance() - 2_000_000 < (float) $total) {
            return;
        }
        $ctx->as('admin');
        $ctx->at('10:15');
        $ctx->post('/debts', [
            'employee_id' => $ids[mt_rand(0, count($ids) - 1)],
            'total_amount' => $total,
            'installment_count' => 3,
            'start_date' => '2026-07-20',
            'description' => 'Pinjaman karyawan demo',
        ]);
        $this->debtMade = true;
    }

    // — OPEX —

    private function makeUtilities(Carbon $date, DemoContext $ctx): void
    {
        // Only on first qualifying day per month (avoid duplicates on 4,5,6)
        $key = 'util_' . $date->format('Y-m');
        if (isset($this->payrollDone[$key])) {
            return;
        }
        $this->payrollDone[$key] = true;

        // Listrik: 400k–900k
        $this->createExpense($date, $ctx, 'Listrik PLN ' . $date->format('M Y'), 'Utilitas', mt_rand(400, 900) * 1000);
        // Air: 100k–250k
        $this->createExpense($date, $ctx, 'Air PDAM ' . $date->format('M Y'), 'Utilitas', mt_rand(100, 250) * 1000);
        // Internet: 300k–450k
        $this->createExpense($date, $ctx, 'Internet ' . $date->format('M Y'), 'Utilitas', mt_rand(300, 450) * 1000);
    }

    private function makeExpense(Carbon $date, DemoContext $ctx): void
    {
        $pool = [
            ['Belanja ATK (nota + pulpen)', 'Alat Tulis', [25000, 150000]],
            ['Kebersihan sabun + lap', 'Kebersihan', [30000, 200000]],
            ['Konsumsi kopi + air galon', 'Konsumsi', [25000, 150000]],
            ['Transport kecamatan', 'Lainnya', [25000, 300000]],
            ['Perbaikan kecil', 'Lainnya', [50000, 300000]],
            ['Listrik tambahan', 'Utilitas', [100000, 900000]],
        ];
        $pick = $pool[mt_rand(0, count($pool) - 1)];
        $this->createExpense($date, $ctx, $pick[0], $pick[1], mt_rand((int)($pick[2][0] / 1000), (int)($pick[2][1] / 1000)) * 1000);
    }

    private function createExpense(Carbon $date, DemoContext $ctx, string $desc, string $category, int $amount): void
    {
        $ctx->as('kasir');
        $ctx->at('13:' . str_pad((string) mt_rand(0, 59), 2, '0', STR_PAD_LEFT));
        $resp = $ctx->post('/expenses', [
            'description' => $desc,
            'category' => $category,
            'amount' => $amount,
            'allocation_type' => 'Dibagi Rata',
            'expense_date' => $date->format('Y-m-d'),
        ]);
        $id = $resp['id'] ?? $resp['data']['id'] ?? null;
        if (! $id) {
            return;
        }
        if ($this->cashBalance() - 2_000_000 < (float) $amount) {
            return;
        }
        $ctx->as('admin');
        $ctx->post("/expenses/{$id}/approve");
        $this->expenseMade++;
    }

    private function rejectExpense(Carbon $date, DemoContext $ctx): void
    {
        $ctx->as('kasir');
        $ctx->at('14:' . str_pad((string) mt_rand(0, 59), 2, '0', STR_PAD_LEFT));
        $resp = $ctx->post('/expenses', [
            'description' => 'Pengeluaran ditolak contoh',
            'category' => 'Lainnya',
            'amount' => mt_rand(50, 150) * 1000,
            'allocation_type' => 'Dibagi Rata',
            'expense_date' => $date->format('Y-m-d'),
        ]);
        $id = $resp['id'] ?? $resp['data']['id'] ?? null;
        if ($id) {
            $ctx->as('admin');
            $ctx->post("/expenses/{$id}/reject");
            $this->expenseRejected++;
        }
    }

    // — Payroll —

    private function payMonth(Carbon $date, DemoContext $ctx, string $month): void
    {
        $ids = $this->activeEmployeeIds();
        foreach ($ids as $id) {
            $ctx->as('admin');
            $preview = $ctx->get('/payrolls/preview', ['employee_id' => $id, 'month' => $month]);
            $net = (float) ($preview['net_salary'] ?? 0);
            if ($this->cashBalance() < $net) {
                continue;
            }
            $ctx->at('09:' . str_pad((string) mt_rand(0, 59), 2, '0', STR_PAD_LEFT));
            $ctx->post('/payrolls', ['employee_id' => $id, 'month' => $month]);
        }
    }

    private function cashBalance(): float
    {
        return (float) DB::table('journal_lines as jl')
            ->join('journal_entries as je', 'jl.journal_entry_id', '=', 'je.id')
            ->join('chart_of_accounts as coa', 'jl.account_id', '=', 'coa.id')
            ->where('coa.code', '1-1110')
            ->value(DB::raw('COALESCE(SUM(jl.debit - jl.credit), 0)'));
    }
}