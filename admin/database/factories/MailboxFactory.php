<?php

namespace Database\Factories;

use App\Models\Domain;
use App\Models\Mailbox;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Mailbox>
 */
class MailboxFactory extends Factory
{
    /**
     * MailboxObserver takes the domain from the address, so the address is built from the domain.
     * The password is hashed by the model ({SHA512-CRYPT}), the plain one is 'correct-horse-battery'.
     */
    public function definition(): array
    {
        return [
            'domain_id' => Domain::factory(),
            'email' => fn (array $attributes) => Str::lower(fake()->unique()->userName()).'@'.Domain::findOrFail($attributes['domain_id'])->name,
            'password' => 'correct-horse-battery',
            'name' => fake()->name(),
            'quota_mb' => config('mail_server.default_quota_mb', 3072),
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => ['is_active' => false]);
    }

    /** A given local part (before @) on the mailbox's domain. */
    public function local(string $local): static
    {
        return $this->state(fn (array $attributes) => [
            'email' => fn (array $attributes) => Str::lower($local).'@'.Domain::findOrFail($attributes['domain_id'])->name,
        ]);
    }
}
