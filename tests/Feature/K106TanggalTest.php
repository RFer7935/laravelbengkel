<?php

namespace Tests\Feature;

use App\Models\Entity;
use App\Models\Expense;
use App\Models\Role;
use App\Models\User;
use App\Support\Tanggal;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** K106: semua tanggal tampil dd/mm/yyyy (helper PHP, ekspor Excel, header halaman). */
class K106TanggalTest extends TestCase
{
    use RefreshDatabase;

    public function test_helper_memformat_tanggal_dan_jam(): void
    {
        $this->assertSame('07/12/2026', Tanggal::fmt('2026-12-07'));
        $this->assertSame('07/12/2026', Tanggal::fmt('2026-12-07 14:30:00'));
        $this->assertSame('07/12/2026 14:30', Tanggal::fmtJam('2026-12-07 14:30:00'));
        $this->assertSame('07/12/2026 14:30', Tanggal::fmtJam(Carbon::create(2026, 12, 7, 14, 30)));
        $this->assertSame('-', Tanggal::fmt(null));
        $this->assertSame('', Tanggal::fmt('', ''));
        // sudah dd/mm/yyyy: tidak boleh dibaca ulang sebagai m/d/Y
        $this->assertSame('07/12/2026', Tanggal::fmt('07/12/2026'));
        $this->assertSame('bukan tanggal', Tanggal::fmt('bukan tanggal'));
    }

    public function test_ekspor_pengeluaran_menulis_tanggal_dd_mm_yyyy(): void
    {
        $this->seed(\Database\Seeders\RoleSeeder::class);
        $admin = User::create([
            'name' => 'Admin', 'username' => 'adm106', 'email' => 'adm106@test.local',
            'password' => bcrypt('password123'), 'role_id' => Role::where('name', 'super_admin')->first()->id, 'is_active' => true,
        ]);
        $entity = Entity::create(['name' => 'Lokasi Utama', 'type' => 'warehouse']);
        Expense::create([
            'description' => 'Listrik', 'category' => 'Utilitas', 'amount' => 100000, 'allocation_type' => 'Dibagi Rata',
            'expense_date' => '2026-12-07', 'entity_id' => $entity->id, 'created_by' => $admin->id, 'status' => 'pending',
        ]);

        $res = $this->actingAs($admin)->get('/api/export/expenses');
        $res->assertOk();
        $sheet = IOFactory::load($res->baseResponse->getFile()->getPathname())->getSheetByName('Pengeluaran');

        $this->assertSame('07/12/2026', (string) $sheet->getCell('B2')->getValue());
    }

    public function test_helper_js_tanggal_dimuat_sinkron_di_head(): void
    {
        $head = file_get_contents(resource_path('views/partials/head.blade.php'));
        $this->assertMatchesRegularExpression("#js/tanggal\\.js'\\)\\s*\\}\\}\\?v=\\{\\{[^}]+\\}\\}\"></script>#", $head);
        $this->assertStringContainsString('resources/js/date-input.js', $head);
    }
}
