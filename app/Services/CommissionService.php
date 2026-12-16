<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Sale;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class CommissionService
{
    /**
     * Calculate commission for an employee for a given month.
     * D3: commission = pendapatan jasa (service_fee lama + item Jasa) × commission_percent / 100
     * Sum over completed sales where mechanic_id = employee, in the payroll month.
     */
    public function forMonth(Employee $employee, string $month): float
    {
        $year = substr($month, 0, 4);
        $monthNum = substr($month, 5, 2);

        $totalServiceFee = Sale::where('mechanic_id', $employee->id)
            ->where('status', Sale::STATUS_COMPLETED)
            ->whereYear('created_at', $year)
            ->whereMonth('created_at', $monthNum)
            ->sum(DB::raw(Sale::serviceRevenueSql('sales'))); // K100a: Biaya Jasa lama + item Jasa

        $commission = $totalServiceFee * $employee->commission_percent / 100;

        return round($commission, 2);
    }

    /**
     * Komisi mekanik untuk siklus gaji rolling: transaksi selesai setelah gajian terakhir s.d. batas akhir periode.
     */
    public function forRollingPeriod(Employee $employee, ?Carbon $afterAt, Carbon $upToAt): float
    {
        if ((float) $employee->commission_percent <= 0) {
            return 0.0;
        }

        $q = Sale::where('mechanic_id', $employee->id)
            ->where('status', Sale::STATUS_COMPLETED)
            ->where('created_at', '<=', $upToAt);

        if ($afterAt !== null) {
            $q->where('created_at', '>', $afterAt);
        }

        $totalServiceFee = $q->sum(DB::raw(Sale::serviceRevenueSql('sales')));

        return round($totalServiceFee * $employee->commission_percent / 100, 2);
    }
}