<?php

namespace Database\Factories;

use App\Models\Domain;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Domain>
 */
class DomainFactory extends Factory
{
    /**
     * A ready DKIM pair is given, so DomainObserver neither generates a key nor writes it to disk.
     * The key is not real: DNS checks of a factory domain fail, use withGeneratedDkim() for a real one.
     */
    public function definition(): array
    {
        return [
            'name' => Str::lower(fake()->unique()->domainWord()).'.test',
            'is_active' => true,
            'dkim_selector' => 'mail',
            'dkim_public_key' => base64_encode(random_bytes(270)),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    /** DomainObserver generates a real key pair and writes the private key to DKIM_KEYS_PATH. */
    public function withGeneratedDkim(): static
    {
        return $this->state(fn (array $attributes) => ['dkim_selector' => null, 'dkim_public_key' => null]);
    }
}
