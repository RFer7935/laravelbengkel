<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Tests for F-06: PUT /api/announcements/{id} update.
 * tests dir .gitignored; git add -f required.
 */
class AnnouncementUpdateTest extends TestCase
{
    use RefreshDatabase;

    protected User $superAdmin;
    protected User $kasir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->superAdmin = User::factory()->create([
            'role_id' => Role::where('name', 'super_admin')->first()->id,
        ]);
        $this->kasir = User::factory()->create([
            'role_id' => Role::where('name', 'kasir')->first()->id,
        ]);
    }

    // (a) super_admin updates title/content -> 200 and the row changes
    public function test_super_admin_updates_announcement_returns_200_and_changes_row(): void
    {
        $announcement = Announcement::create([
            'title' => 'Judul Lama',
            'content' => 'Konten lama',
            'user_id' => $this->superAdmin->id,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->putJson("/api/announcements/{$announcement->id}", [
                'title' => 'Judul Baru',
                'content' => 'Konten baru',
            ]);

        $response->assertStatus(200);
        $response->assertJsonPath('title', 'Judul Baru');
        $response->assertJsonPath('content', 'Konten baru');

        $announcement->refresh();
        $this->assertEquals('Judul Baru', $announcement->title);
        $this->assertEquals('Konten baru', $announcement->content);
    }

    // (b) kasir -> 403
    public function test_kasir_updates_announcement_returns_403(): void
    {
        $announcement = Announcement::create([
            'title' => 'Judul',
            'content' => 'Konten',
            'user_id' => $this->superAdmin->id,
        ]);

        $response = $this->actingAs($this->kasir)
            ->putJson("/api/announcements/{$announcement->id}", [
                'title' => 'Judul Diubah',
                'content' => 'Konten Diubah',
            ]);

        $response->assertStatus(403);
    }

    // (c) empty title -> 422
    public function test_update_announcement_with_empty_title_returns_422(): void
    {
        $announcement = Announcement::create([
            'title' => 'Judul',
            'content' => 'Konten',
            'user_id' => $this->superAdmin->id,
        ]);

        $response = $this->actingAs($this->superAdmin)
            ->putJson("/api/announcements/{$announcement->id}", [
                'title' => '',
                'content' => 'Konten baru',
            ]);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors('title');
    }
}