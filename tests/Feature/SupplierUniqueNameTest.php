<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SupplierUniqueNameTest extends TestCase
{
    use RefreshDatabase;

    protected Supplier $existingSupplier;
    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $masterDataRole = Role::where('name', 'super_admin')->first();
        $this->user = User::factory()->create(['role_id' => $masterDataRole->id]);

        $this->existingSupplier = Supplier::create([
            'name' => 'PT Astra Otoparts',
            'contact_person' => 'John Doe',
            'phone' => '08123456789',
            'address' => 'Jl. Merdeka 10',
        ]);
    }

    public function test_create_case_insensitive_duplicate_fails(): void
    {
        $this->actingAs($this->user);
        $response = $this->postJson('/api/suppliers', [
            'name' => 'pt astra otoparts',
            'contact_person' => 'Jane Doe',
            'phone' => '08198765432',
        ]);

        $response->assertStatus(422);
        $response->assertJsonFragment(['message' => 'Nama supplier sudah ada.']);
        $this->assertEquals(1, Supplier::count(), 'Supplier should not be created');
    }

    public function test_rename_to_existing_supplier_name_fails(): void
    {
        $this->actingAs($this->user);
        $newSupplier = Supplier::create([
            'name' => 'Brand Baru',
            'contact_person' => 'Test',
            'phone' => '08000000000',
        ]);

        $response = $this->putJson("/api/suppliers/{$newSupplier->id}", [
            'name' => 'PT Astra Otoparts',
        ]);

        $response->assertStatus(422);
        $response->assertJsonFragment(['message' => 'Nama supplier sudah ada.']);
    }

    public function test_update_legacy_duplicate_with_unchanged_name_succeeds(): void
    {
        $this->actingAs($this->user);
        $legacyDuplicate = Supplier::create([
            'name' => 'PT Astra Otoparts',
            'contact_person' => 'Duplicate Contact',
            'phone' => '08111111111',
            'address' => 'Duplicate Address',
        ]);

        $response = $this->putJson("/api/suppliers/{$legacyDuplicate->id}", [
            'name' => 'PT Astra Otoparts',
            'phone' => '08999999999',
            'address' => 'Updated Address',
        ]);

        $response->assertStatus(200);
        $legacyDuplicate->refresh();
        $this->assertEquals('08999999999', $legacyDuplicate->phone);
        $this->assertEquals('Updated Address', $legacyDuplicate->address);
        $this->assertEquals(2, Supplier::count(), 'Both suppliers should still exist');
    }

    public function test_rename_to_unique_name_succeeds(): void
    {
        $this->actingAs($this->user);
        $response = $this->putJson("/api/suppliers/{$this->existingSupplier->id}", [
            'name' => 'PT Baru yang Unik',
            'phone' => '08123456789',
        ]);

        $response->assertStatus(200);
        $this->existingSupplier->refresh();
        $this->assertEquals('PT Baru yang Unik', $this->existingSupplier->name);
        $this->assertEquals(1, Supplier::count());
    }
}