<?php

namespace Database\Factories;

use App\Models\WaNumber;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WaNumber>
 */
class WaNumberFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'connect_method' => 'qr',
            'name' => fake()->company(),
            'status' => 'pending',
        ];
    }

    public function connected(?string $phone = null): static
    {
        return $this->state(fn () => ['status' => 'connected', 'phone' => $phone ?? '91'.fake()->numerify('9#########'), 'connected_at' => now()]);
    }
}
