<?php

use App\Services\AttendancePayService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payrolls')) {
            Schema::table('payrolls', function (Blueprint $table) {
                if (! Schema::hasColumn('payrolls', 'period_start')) {
                    $table->date('period_start')->nullable()->after('period_month');
                }
                if (! Schema::hasColumn('payrolls', 'period_end')) {
                    $table->date('period_end')->nullable()->after('period_start');
                }
            });

            $indexes = collect(Schema::getIndexes('payrolls'))->pluck('name')->all();

            // Add non-unique index on (employee_id, period_month) BEFORE dropping the unique index
            // so the foreign key on employee_id keeps a backing index in MySQL 8.4.
            if (! in_array('payrolls_employee_period_idx', $indexes, true)) {
                Schema::table('payrolls', function (Blueprint $table) {
                    $table->index(['employee_id', 'period_month'], 'payrolls_employee_period_idx');
                });
            }

            if (in_array('payrolls_employee_id_period_month_unique', $indexes, true)) {
                Schema::table('payrolls', function (Blueprint $table) {
                    $table->dropUnique('payrolls_employee_id_period_month_unique');
                });
            }
        }

        if (Schema::hasTable('attendances')) {
            Schema::table('attendances', function (Blueprint $table) {
                if (! Schema::hasColumn('attendances', 'payroll_id')) {
                    $table->foreignId('payroll_id')->nullable()->after('sunday_pay_mode')
                        ->constrained('payrolls')->nullOnDelete();
                }
            });

            $attIndexes = collect(Schema::getIndexes('attendances'))->pluck('name')->all();
            if (! in_array('attendances_emp_payroll_date_idx', $attIndexes, true)) {
                Schema::table('attendances', function (Blueprint $table) {
                    $table->index(['employee_id', 'payroll_id', 'date'], 'attendances_emp_payroll_date_idx');
                });
            }
        }

        AttendancePayService::backfillLegacyPayrolls();
    }

    public function down(): void
    {
        if (Schema::hasTable('attendances')) {
            $attIndexes = collect(Schema::getIndexes('attendances'))->pluck('name')->all();
            Schema::table('attendances', function (Blueprint $table) use ($attIndexes) {
                if (in_array('attendances_emp_payroll_date_idx', $attIndexes, true)) {
                    $table->dropIndex('attendances_emp_payroll_date_idx');
                }
                if (Schema::hasColumn('attendances', 'payroll_id')) {
                    $table->dropConstrainedForeignId('payroll_id');
                }
            });
        }

        if (Schema::hasTable('payrolls')) {
            $indexes = collect(Schema::getIndexes('payrolls'))->pluck('name')->all();
            $hasDuplicates = DB::table('payrolls')
                ->select('employee_id', 'period_month')
                ->groupBy('employee_id', 'period_month')
                ->havingRaw('COUNT(*) > 1')
                ->exists();

            if (! $hasDuplicates && ! in_array('payrolls_employee_id_period_month_unique', $indexes, true)) {
                Schema::table('payrolls', function (Blueprint $table) {
                    $table->unique(['employee_id', 'period_month'], 'payrolls_employee_id_period_month_unique');
                });
            }

            if (! $hasDuplicates && in_array('payrolls_employee_period_idx', $indexes, true)) {
                Schema::table('payrolls', function (Blueprint $table) {
                    $table->dropIndex('payrolls_employee_period_idx');
                });
            }

            Schema::table('payrolls', function (Blueprint $table) {
                foreach (['period_end', 'period_start'] as $col) {
                    if (Schema::hasColumn('payrolls', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
