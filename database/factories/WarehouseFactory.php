<?php

namespace Database\Factories;

use App\Models\Entity;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'entity_id' => null,
            'name'      => 'Gudang ' . strtoupper(fake()->unique()->word()),
            'code'      => 'WH-' . str_pad((string) fake()->numberBetween(1, 9999), 2, '0', STR_PAD_LEFT),
            'address'   => fake()->address(),
            'is_active' => true,
        ];
    }
}
