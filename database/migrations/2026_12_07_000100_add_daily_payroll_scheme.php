<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// K105d: skema gaji harian. Semua kolom punya bawaan aman: pegawai lama tetap 'bulanan' dan tidak berubah.
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('employees')) {
            Schema::table('employees', function (Blueprint $table) {
                if (! Schema::hasColumn('employees', 'salary_scheme')) {
                    $table->string('salary_scheme', 10)->default('bulanan');
                }
                foreach (['daily_rate', 'sunday_rate', 'meal_allowance'] as $col) {
                    if (! Schema::hasColumn('employees', $col)) {
                        $table->decimal($col, 15, 2)->default(0);
                    }
                }
            });
        }

        if (Schema::hasTable('attendances')) {
            Schema::table('attendances', function (Blueprint $table) {
                if (! Schema::hasColumn('attendances', 'day_rate')) {
                    $table->decimal('day_rate', 15, 2)->nullable();
                }
                if (! Schema::hasColumn('attendances', 'meal_taken')) {
                    $table->boolean('meal_taken')->default(false);
                }
                if (! Schema::hasColumn('attendances', 'meal_amount')) {
                    $table->decimal('meal_amount', 15, 2)->default(0);
                }
                if (! Schema::hasColumn('attendances', 'sunday_pay_mode')) {
                    $table->string('sunday_pay_mode', 10)->nullable();
                }
            });
        }

        if (Schema::hasTable('payrolls')) {
            Schema::table('payrolls', function (Blueprint $table) {
                if (! Schema::hasColumn('payrolls', 'meal_deduction')) {
                    $table->decimal('meal_deduction', 15, 2)->default(0);
                }
                if (! Schema::hasColumn('payrolls', 'daily_breakdown')) {
                    $table->json('daily_breakdown')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        foreach (['employees' => ['salary_scheme', 'daily_rate', 'sunday_rate', 'meal_allowance'],
                  'attendances' => ['day_rate', 'meal_taken', 'meal_amount', 'sunday_pay_mode'],
                  'payrolls' => ['meal_deduction', 'daily_breakdown']] as $table => $cols) {
            foreach ($cols as $col) {
                if (Schema::hasColumn($table, $col)) {
                    Schema::table($table, fn (Blueprint $t) => $t->dropColumn($col));
                }
            }
        }
    }
};
