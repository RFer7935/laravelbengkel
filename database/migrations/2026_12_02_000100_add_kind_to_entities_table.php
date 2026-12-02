<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * K95a: entitas = pemilik pembukuan (NPWP), terpisah dari gudang.
 * Baris lama jadi kind 'legacy'; 5 baris baru disisipkan di sini (idempotent per code)
 * karena seeder tidak jalan di DB live.
 */
return new class extends Migration
{
    private array $rows = [
        ['code' => 'MSY',        'name' => 'MISYANTO (BILLY MOTOR)',      'owner_name' => 'MISYANTO', 'kind' => 'owner'],
        ['code' => 'BLM',        'name' => 'BILIAM (USAHA BARU)',         'owner_name' => 'BILIAM',   'kind' => 'owner'],
        ['code' => 'DNL',        'name' => 'DANIEL (GUNAUTAMA MANDIRI)',  'owner_name' => 'DANIEL',   'kind' => 'owner'],
        ['code' => 'ABC',        'name' => 'ENTITAS ABC',                 'owner_name' => null,       'kind' => 'shared'],
        ['code' => 'SALDO-AWAL', 'name' => 'SALDO AWAL (<2027)',          'owner_name' => null,       'kind' => 'opening'],
    ];

    public function up(): void
    {
        if (!Schema::hasTable('entities')) {
            return;
        }

        if (!Schema::hasColumn('entities', 'kind')) {
            Schema::table('entities', function (Blueprint $table) {
                $table->string('kind', 16)->default('legacy')->index()->after('description');
                $table->string('code', 20)->nullable()->unique()->after('kind');
                $table->string('npwp', 32)->nullable()->after('code');
                $table->string('owner_name', 100)->nullable()->after('npwp');
            });
        }

        foreach ($this->rows as $row) {
            if (DB::table('entities')->where('code', $row['code'])->exists()) {
                continue;
            }
            DB::table('entities')->insert($row + [
                'is_active'  => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        if (!Schema::hasColumn('entities', 'kind')) {
            return;
        }

        DB::table('entities')->whereIn('code', array_column($this->rows, 'code'))->delete();
        Schema::table('entities', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropIndex(['kind']);
            $table->dropColumn(['kind', 'code', 'npwp', 'owner_name']);
        });
    }
};
