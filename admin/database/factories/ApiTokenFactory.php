<?php

namespace Database\Factories;

use App\Models\ApiToken;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ApiToken>
 */
class ApiTokenFactory extends Factory
{
    /** Every zone by default. The plain text is not kept, use ApiToken::issue() when a test needs to send it. */
    public function definition(): array
    {
        $plain = 'mst_'.Str::random(40);

        return [
            'name' => fake()->company().' integration',
            'token_hash' => ApiToken::hash($plain),
            'token_hint' => substr($plain, -4),
            'scopes' => ApiToken::SCOPES,
            'created_by' => null,
            'last_used_at' => null,
        ];
    }

    /** @param  array<int, string>  $scopes */
    public function scopes(array $scopes): static
    {
        return $this->state(fn (array $attributes) => ['scopes' => $scopes]);
    }
}
