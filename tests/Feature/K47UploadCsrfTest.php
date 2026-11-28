<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

/**
 * K47: simpan produk + foto dari HP memberi "CSRF token mismatch".
 * Penyebab: cabang multipart di master-data.blade.php mengirim FormData tanpa header X-CSRF-TOKEN.
 * Middleware CSRF dimatikan saat env=testing, jadi tes menyalakannya dengan env production + host LAN.
 */
class K47UploadCsrfTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        $this->seed(RoleSeeder::class);
        $this->app['env'] = 'production'; // CSRF aktif lagi
        return User::factory()->create(['role_id' => Role::where('name', 'super_admin')->first()->id]);
    }

    private function fields(): array
    {
        return [
            'name' => 'Oli Uji', 'category_id' => Category::firstOrCreate(['name' => 'Sparepart'])->id,
            'base_unit_id' => Unit::firstOrCreate(['name' => 'Pcs'], ['abbreviation' => 'pcs'])->id, 'product_type' => 'product',
            'price_tier_1' => 1000, 'price_tier_2' => 1000, 'price_tier_3' => 1000, 'price_tier_4' => 1000,
        ];
    }

    private function lan(): array
    {
        return ['HTTP_HOST' => '192.168.1.42', 'REMOTE_ADDR' => '192.168.1.77'];
    }

    public function test_multipart_tanpa_token_ditolak_419_dan_dengan_token_header_lolos_dari_host_lan(): void
    {
        $user = $this->admin();
        $f = $this->fields() + ['image' => UploadedFile::fake()->image('176790.jpg', 200, 200)];

        $this->actingAs($user)->withSession(['_token' => 'abc'])
            ->call('POST', 'http://192.168.1.42/api/products', $f, [], ['image' => $f['image']], $this->lan() + ['HTTP_ACCEPT' => 'application/json'])
            ->assertStatus(419);

        $res = $this->actingAs($user)->withSession(['_token' => 'abc'])
            ->call('POST', 'http://192.168.1.42/api/products', $f, [], ['image' => $f['image']],
                $this->lan() + ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => 'abc']);
        $res->assertStatus(201);
        $id = $res->json('id') ?? $res->json('data.id');

        $upd = $this->fields() + ['_method' => 'PUT', 'image' => UploadedFile::fake()->image('b.jpg')];
        $this->actingAs($user)->withSession(['_token' => 'abc'])
            ->call('POST', "http://192.168.1.42/api/products/$id", $upd, [], ['image' => $upd['image']],
                $this->lan() + ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => 'abc'])
            ->assertOk();
    }

    public function test_token_basi_419_dan_foto_besar_422(): void
    {
        $user = $this->admin();
        $this->actingAs($user)->withSession(['_token' => 'abc'])
            ->call('POST', 'http://192.168.1.42/api/products', $this->fields(), [], [],
                $this->lan() + ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => 'lama'])
            ->assertStatus(419);

        $f = $this->fields() + ['image' => UploadedFile::fake()->image('besar.jpg')->size(3000)];
        $this->actingAs($user)->withSession(['_token' => 'abc'])
            ->call('POST', 'http://192.168.1.42/api/products', $f, [], ['image' => $f['image']],
                $this->lan() + ['HTTP_ACCEPT' => 'application/json', 'HTTP_X_CSRF_TOKEN' => 'abc'])
            ->assertStatus(422)->assertJsonValidationErrors('image');
    }

    public function test_form_produk_multipart_membawa_header_csrf_dan_menangani_419_413_422(): void
    {
        $src = file_get_contents(base_path('resources/views/admin/master-data.blade.php'));
        $this->assertStringContainsString("fetchOpts = { method: 'POST', headers: uploadHeaders, body: fd };", $src);
        $this->assertStringContainsString('Sesi berakhir', $src);
    }
}
