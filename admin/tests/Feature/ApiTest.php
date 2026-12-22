<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    /** Issues a real token (its plain text is needed for the header) and returns the headers to send with a request. */
    private function auth(array $scopes = ApiToken::SCOPES): array
    {
        [, $plain] = ApiToken::issue('Test app', $scopes);

        return ['Authorization' => 'Bearer '.$plain];
    }

    // ---- Tokens: who may come in -------------------------------------------------------------

    public function test_a_request_without_a_token_is_refused(): void
    {
        $this->getJson('/api/v1/domains')->assertUnauthorized();
    }

    public function test_an_unknown_token_is_refused(): void
    {
        $this->getJson('/api/v1/domains', ['Authorization' => 'Bearer mst_nope'])->assertUnauthorized();
    }

    public function test_a_token_works_only_in_its_own_zones(): void
    {
        $headers = $this->auth(['domains']);

        $this->getJson('/api/v1/domains', $headers)->assertOk();
        $this->getJson('/api/v1/mailboxes', $headers)->assertForbidden();
        $this->getJson('/api/v1/users', $headers)->assertForbidden();
    }

    public function test_only_the_hash_of_a_token_is_stored(): void
    {
        [$token, $plain] = ApiToken::issue('Test app', ['domains']);

        $this->assertNotSame($plain, $token->token_hash);
        $this->assertSame(hash('sha256', $plain), $token->token_hash);
        $this->assertDatabaseMissing('api_tokens', ['token_hash' => $plain]);
    }

    public function test_using_a_token_records_the_time(): void
    {
        [$token, $plain] = ApiToken::issue('Test app', ['domains']);

        $this->getJson('/api/v1/domains', ['Authorization' => 'Bearer '.$plain])->assertOk();

        $this->assertNotNull($token->fresh()->last_used_at);
    }

    // ---- Domains ------------------------------------------------------------------------------

    public function test_a_domain_is_created_in_lowercase_with_a_dkim_key(): void
    {
        $this->postJson('/api/v1/domains', ['name' => 'Example.COM'], $this->auth())
            ->assertCreated()
            ->assertJsonPath('data.name', 'example.com')
            ->assertJsonPath('data.dkim_selector', 'mail');

        $this->assertDatabaseHas('domains', ['name' => 'example.com']);
    }

    public function test_a_bad_or_repeated_domain_is_rejected(): void
    {
        Domain::factory()->create(['name' => 'taken.test']);
        $headers = $this->auth();

        $this->postJson('/api/v1/domains', ['name' => 'taken.test'], $headers)->assertUnprocessable();
        $this->postJson('/api/v1/domains', ['name' => 'not a domain'], $headers)->assertUnprocessable();
    }

    public function test_a_domain_can_be_switched_off(): void
    {
        $domain = Domain::factory()->create();

        $this->patchJson("/api/v1/domains/{$domain->id}", ['is_active' => false], $this->auth())->assertOk();

        $this->assertFalse($domain->fresh()->is_active);
    }

    public function test_a_domain_with_mailboxes_is_not_deleted(): void
    {
        $domain = Domain::factory()->create();
        Mailbox::factory()->for($domain)->create();

        $this->deleteJson("/api/v1/domains/{$domain->id}", [], $this->auth())->assertConflict();

        $this->assertModelExists($domain);
    }

    public function test_an_empty_domain_is_deleted(): void
    {
        $domain = Domain::factory()->create();

        $this->deleteJson("/api/v1/domains/{$domain->id}", [], $this->auth())->assertNoContent();

        $this->assertModelMissing($domain);
    }

    // ---- Mailboxes ----------------------------------------------------------------------------

    public function test_a_mailbox_is_created_on_an_active_domain(): void
    {
        Domain::factory()->create(['name' => 'example.com']);

        $this->postJson('/api/v1/mailboxes', [
            'email' => 'Info@Example.com', 'password' => 'long-enough-1',
        ], $this->auth())
            ->assertCreated()
            ->assertJsonPath('data.email', 'info@example.com')
            ->assertJsonPath('data.domain', 'example.com')
            ->assertJsonMissingPath('data.password');

        $this->assertDatabaseHas('mailboxes', ['email' => 'info@example.com']);
    }

    public function test_a_mailbox_on_an_unknown_or_disabled_domain_is_rejected(): void
    {
        Domain::factory()->inactive()->create(['name' => 'off.test']);
        $headers = $this->auth();

        $this->postJson('/api/v1/mailboxes', ['email' => 'a@invented.test', 'password' => 'long-enough-1'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/mailboxes', ['email' => 'a@off.test', 'password' => 'long-enough-1'], $headers)
            ->assertUnprocessable()->assertJsonValidationErrors('email');
    }

    public function test_the_password_of_a_mailbox_is_changed_and_hashed(): void
    {
        $mailbox = Mailbox::factory()->create();
        $before = $mailbox->password;

        $this->patchJson("/api/v1/mailboxes/{$mailbox->id}", ['password' => 'new-long-password'], $this->auth())->assertOk();

        $after = $mailbox->fresh()->password;
        $this->assertNotSame($before, $after);
        $this->assertStringStartsWith('{SHA512-CRYPT}', $after);
    }

    public function test_mailboxes_are_filtered_by_domain(): void
    {
        $a = Domain::factory()->create(['name' => 'a.test']);
        $b = Domain::factory()->create(['name' => 'b.test']);
        Mailbox::factory()->for($a)->local('one')->create();
        Mailbox::factory()->for($b)->local('two')->create();

        $this->getJson('/api/v1/mailboxes?domain=a.test', $this->auth())
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.email', 'one@a.test');
    }

    // ---- Users --------------------------------------------------------------------------------

    public function test_a_user_is_created_with_access_to_a_mailbox(): void
    {
        $mailbox = Mailbox::factory()->create();

        $this->postJson('/api/v1/users', [
            'name' => 'Ann', 'email' => 'Ann@client.test', 'password' => 'long-enough-password',
            'mailbox_ids' => [$mailbox->id],
        ], $this->auth())
            ->assertCreated()
            ->assertJsonPath('data.email', 'ann@client.test')
            ->assertJsonPath('data.is_admin', false)
            ->assertJsonPath('data.verified', false)
            ->assertJsonPath('data.mailboxes.0.id', $mailbox->id);

        $user = User::where('email', 'ann@client.test')->first();
        $this->assertSame([$mailbox->id], $user->assignedMailboxIds());
        $this->assertSame([], $user->managedDomainIds());
    }

    public function test_a_user_cannot_be_made_an_administrator_through_the_api(): void
    {
        $this->postJson('/api/v1/users', [
            'name' => 'Eve', 'email' => 'eve@client.test', 'password' => 'long-enough-password', 'is_admin' => true,
        ], $this->auth())->assertCreated();

        $this->assertFalse(User::where('email', 'eve@client.test')->first()->isAdmin());
    }

    public function test_a_mailbox_is_attached_and_detached(): void
    {
        $user = User::factory()->create();
        $mailbox = Mailbox::factory()->create();
        $headers = $this->auth();

        $this->postJson("/api/v1/users/{$user->id}/mailboxes", ['mailbox_id' => $mailbox->id], $headers)->assertOk();
        $this->postJson("/api/v1/users/{$user->id}/mailboxes", ['mailbox_id' => $mailbox->id], $headers)->assertOk();
        $this->assertCount(1, $user->mailboxes()->get());

        $this->deleteJson("/api/v1/users/{$user->id}/mailboxes/{$mailbox->id}", [], $headers)->assertOk();
        $this->assertCount(0, $user->mailboxes()->get());
    }

    public function test_an_unknown_mailbox_cannot_be_attached(): void
    {
        $user = User::factory()->create();

        $this->postJson("/api/v1/users/{$user->id}/mailboxes", ['mailbox_id' => 9999], $this->auth())
            ->assertUnprocessable()->assertJsonValidationErrors('mailbox_id');
    }

    public function test_an_administrator_cannot_be_changed_or_deleted_through_the_api(): void
    {
        $admin = User::factory()->admin()->create();
        $headers = $this->auth();

        $this->patchJson("/api/v1/users/{$admin->id}", ['password' => 'takeover-password-1'], $headers)->assertForbidden();
        $this->deleteJson("/api/v1/users/{$admin->id}", [], $headers)->assertForbidden();

        $this->assertModelExists($admin);
    }

    public function test_a_user_is_deleted(): void
    {
        $user = User::factory()->create();

        $this->deleteJson("/api/v1/users/{$user->id}", [], $this->auth())->assertNoContent();

        $this->assertModelMissing($user);
    }
}
