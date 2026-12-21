<?php

namespace Database\Factories;

use App\Models\Alias;
use App\Models\Domain;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Alias>
 */
class AliasFactory extends Factory
{
    /** AliasObserver takes the domain from the source address, so the source is built from the domain. */
    public function definition(): array
    {
        return [
            'domain_id' => Domain::factory(),
            'source' => fn (array $attributes) => Str::lower(fake()->unique()->userName()).'@'.Domain::findOrFail($attributes['domain_id'])->name,
            'destination' => fake()->safeEmail(),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    /** Every address of the domain without its own mailbox or alias (@domain.tld). */
    public function catchAll(): static
    {
        return $this->state(fn (array $attributes) => [
            'source' => fn (array $attributes) => '@'.Domain::findOrFail($attributes['domain_id'])->name,
        ]);
    }
}
