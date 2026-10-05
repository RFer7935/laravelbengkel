<?php

use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    protected const CODE = '2-4130';
    protected const NAME = 'HUTANG PPh 21';
    protected const TYPE = 'liability';
    protected const NORMAL_BALANCE = 'credit';

    public function up(): void
    {
        $exists = \DB::table('chart_of_accounts')
            ->where('code', self::CODE)
            ->where('entity_id', null)
            ->exists();

        $parent = \DB::table('chart_of_accounts')
            ->where('code', '2-4000')
            ->where('entity_id', null)
            ->first();

        if (! $parent) {
            return;
        }

        if (! $exists) {
            \DB::table('chart_of_accounts')->insert([
                'code'           => self::CODE,
                'name'           => self::NAME,
                'type'           => self::TYPE,
                'node_type'      => 'detail',
                'currency'       => 'IDR',
                'is_cash_bank'   => false,
                'group_code'     => 2,
                'normal_balance' => self::NORMAL_BALANCE,
                'parent_id'      => $parent->id,
                'description'    => 'PPh 21 withholding on payroll',
                'is_active'      => true,
                'entity_id'      => null,
                'created_at'     => now(),
                'updated_at'     => now(),
            ]);
        }
    }

    public function down(): void
    {
        \DB::table('chart_of_accounts')
            ->where('code', self::CODE)
            ->where('entity_id', null)
            ->delete();
    }
};