<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTokenPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_admin_creates_a_token_and_sees_it_once(): void
    {
        $this->actingAsAdmin()
            ->post('/api-tokens', ['name' => 'Billing', 'scopes' => ['domains', 'users']])
            ->assertRedirect()
            ->assertSessionHas('new_token');

        $token = ApiToken::firstWhere('name', 'Billing');
        $this->assertSame(['domains', 'users'], $token->scopes);

        // The plain token from the flash really opens the API.
        $plain = session('new_token')['value'];
        $this->getJson('/api/v1/domains', ['Authorization' => 'Bearer '.$plain])->assertOk();
    }

    public function test_the_list_never_contains_the_token_itself(): void
    {
        ApiToken::factory()->create(['name' => 'Billing']);

        $this->actingAsAdmin()->get('/api-tokens')
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('tokens.0.name', 'Billing')
                ->missing('tokens.0.token_hash')
                ->where('newToken', null));
    }

    public function test_a_token_needs_a_name_and_known_zones(): void
    {
        $admin = $this->actingAsAdmin();

        $admin->post('/api-tokens', ['name' => 'X', 'scopes' => []])->assertSessionHasErrors('scopes');
        $admin->post('/api-tokens', ['name' => 'X', 'scopes' => ['everything']])->assertSessionHasErrors('scopes.0');
        $admin->post('/api-tokens', ['name' => '', 'scopes' => ['domains']])->assertSessionHasErrors('name');

        $this->assertSame(0, ApiToken::count());
    }

    public function test_a_revoked_token_stops_working(): void
    {
        [$token, $plain] = ApiToken::issue('Old', ['domains']);

        $this->actingAsAdmin()->delete("/api-tokens/{$token->id}")->assertRedirect();

        $this->getJson('/api/v1/domains', ['Authorization' => 'Bearer '.$plain])->assertUnauthorized();
    }

    public function test_a_regular_user_cannot_reach_the_page(): void
    {
        $user = User::factory()->create();

        $this->actingAsFullyAuthenticated($user)->get('/api-tokens')->assertForbidden();
        $this->actingAsFullyAuthenticated($user)->post('/api-tokens', ['name' => 'X', 'scopes' => ['domains']])->assertForbidden();
        $this->assertSame(0, ApiToken::count());
    }
}
