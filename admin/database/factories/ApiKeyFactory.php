<?php

namespace Database\Factories;

use App\Models\ApiKey;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ApiKey>
 */
class ApiKeyFactory extends Factory
{
    /** A made-up Cloudflare token: requests to Cloudflare with it fail. */
    public function definition(): array
    {
        $token = Str::random(40);

        return [
            'provider' => ApiKey::CLOUDFLARE,
            'name' => fake()->company().' Cloudflare',
            'token' => $token,
            'token_hint' => substr($token, -4),
            'created_by' => null,
            'last_used_at' => null,
        ];
    }
}
