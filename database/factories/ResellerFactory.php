<?php

namespace Database\Factories;

use App\Models\Reseller;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Reseller>
 */
class ResellerFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'owner_user_id' => User::factory(),
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'status' => Reseller::STATUS_ACTIVE,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Reseller $reseller) {
            $reseller->owner->forceFill(['reseller_id' => $reseller->id])->save();
            $reseller->branding()->create(['app_name' => $reseller->name]);
        });
    }

    /**
     * A verified custom domain pointing at this reseller.
     */
    public function withDomain(string $domain): static
    {
        return $this->afterCreating(fn (Reseller $reseller) => $reseller->domains()->create([
            'domain' => $domain,
            'verified_at' => now(),
            'ssl_status' => 'active',
        ]));
    }
}
