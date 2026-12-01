<?php

namespace Database\Factories;

use App\Enums\WorkspaceRole;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Workspace>
 */
class WorkspaceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'owner_id' => User::factory(),
            'status' => Workspace::STATUS_ACTIVE,
            'timezone' => 'Asia/Kolkata',
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Workspace $workspace) {
            $workspace->users()->syncWithoutDetaching([$workspace->owner_id => ['role' => WorkspaceRole::Owner->value]]);
        });
    }

    public function suspended(): static
    {
        return $this->state(fn () => ['status' => Workspace::STATUS_SUSPENDED]);
    }
}
