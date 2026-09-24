<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Sale;
use Illuminate\Support\Facades\DB;

class CommissionService
{
    /**
     * Calculate commission for an employee for a given month.
     * D3: commission = service_fee × commission_percent / 100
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
            ->sum('service_fee');

        $commission = $totalServiceFee * $employee->commission_percent / 100;

        return round($commission, 2);
    }
}