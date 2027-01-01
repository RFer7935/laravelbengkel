<?php

namespace Tests\Feature\Regresi;

use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

/** K229: halaman tanpa login tidak boleh mengirim kredensial apa pun ke browser. */
class K229PilihPeranAmanTest extends TestCase
{
    use RefreshDatabase;

    private const PERAN = ['admin', 'kasir', 'gudang', 'pegawai'];

    /** Literal objek JavaScript berisi kata sandi, mis. kunci password diikuti teks berkutip. */
    private const LITERAL = '/\bpassword["\']?\s*:\s*(["\'`])(?:(?!\1).)+\1/i';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_pilih_peran_tanpa_login_bersih(): void
    {
        $html = $this->get('/choose-role')->assertOk()->getContent();

        $this->assertStringNotContainsStringIgnoringCase('password', $html);
        $this->assertStringNotContainsString('localStorage.setItem', $html);
        $this->assertStringContainsString("localStorage.removeItem('bengkel_users')", $html);
        foreach (self::PERAN as $peran) {
            $this->assertStringContainsString(route('login', ['peran' => $peran]), $html);
        }
    }

    public function test_login_tanpa_login_bersih(): void
    {
        foreach (self::PERAN as $peran) {
            $html = $this->get('/login?peran=' . $peran)->assertOk()->getContent();

            $this->assertSame(1, preg_match('/<input[^>]*name="password"[^>]*>/', $html, $input), $peran);
            $this->assertStringNotContainsString('value=', $input[0]);
            $this->assertDoesNotMatchRegularExpression(self::LITERAL, $html);
            $this->assertStringContainsString("localStorage.removeItem('bengkel_users')", $html);
        }
    }

    public function test_sumber_tampilan_dan_js_tidak_memuat_kredensial(): void
    {
        $files = array_merge(File::allFiles(resource_path('views')), File::allFiles(public_path('js')));

        foreach ($files as $file) {
            $isi = $file->getContents();
            $this->assertDoesNotMatchRegularExpression(self::LITERAL, $isi, $file->getPathname());
            $this->assertDoesNotMatchRegularExpression('/setItem\(\s*["\'`]bengkel_users/', $isi, $file->getPathname());
        }
    }

    public function test_masuk_dengan_ingat_saya_tetap_jalan(): void
    {
        $sandi = Str::random(20);
        $user = User::factory()->create([
            'role_id' => Role::where('name', 'kasir')->first()->id,
            'password' => $sandi,
            'is_active' => true,
        ]);

        $this->post('/login', ['username' => $user->username, 'password' => $sandi, 'remember' => 'on'])
            ->assertRedirect(route('dashboard.cashier'))
            ->assertCookie(Auth::guard('web')->getRecallerName());

        $this->assertAuthenticatedAs($user);
    }
}
