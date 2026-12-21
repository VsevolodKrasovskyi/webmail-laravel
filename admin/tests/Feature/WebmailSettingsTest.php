<?php

namespace Tests\Feature;

use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\MailRule;
use App\Services\SieveClient;
use App\Services\WebmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebmailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private Mailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();

        config(['mail_server.dovecot_master_password' => 'x']);
        $domain = Domain::create(['name' => 'a.test']);
        $this->mailbox = Mailbox::create(['domain_id' => $domain->id, 'email' => 'me@a.test', 'password' => 'x', 'quota_mb' => 100]);
        $this->actingAsAdmin()->withSession(['webmail_credentials' => encrypt(['email' => 'me@a.test', 'password' => 'x'])]);
    }

    private function folders(): void
    {
        $this->mock(WebmailService::class)->shouldReceive('listFolders')->andReturn([
            ['name' => '__ALL__', 'label' => 'All mail', 'virtual' => true],
            ['name' => 'INBOX', 'label' => 'Inbox'],
            ['name' => 'Work', 'label' => 'Work'],
        ]);
    }

    private function rulePayload(array $override = []): array
    {
        return $override + [
            'name' => 'Work mail', 'match' => 'all',
            'conditions' => [['field' => 'from', 'op' => 'contains', 'value' => '@acme.org']],
            'actions' => [['type' => 'move', 'folder' => 'Work'], ['type' => 'read']],
        ];
    }

    public function test_the_signature_is_cleaned_saved_and_returned(): void
    {
        $this->putJson('/webmail/settings/signature', ['signature' => '<p>Best,<script>x</script> Test</p>'])
            ->assertOk()->assertJsonPath('signature', '<p>Best, Test</p>');
        $this->putJson('/webmail/settings/signature', ['signature' => '<table><tr><td style="color:red">A</td></tr></table>'])
            ->assertOk()->assertJsonPath('signature', '<table><tr><td style="color:red">A</td></tr></table>');
        $this->putJson('/webmail/settings/signature', ['signature' => '<p>Best,<script>x</script> Test</p>'])->assertOk();

        $this->getJson('/webmail/settings')->assertJsonPath('signature', '<p>Best, Test</p>');
        $this->get('/webmail')->assertInertia(fn ($p) => $p->where('signature', '<p>Best, Test</p>'));

        $this->putJson('/webmail/settings/signature', ['signature' => '<p> </p>'])->assertOk()->assertJsonPath('signature', null);
    }

    public function test_swipe_actions_have_defaults_can_be_changed_and_reject_unknown_values(): void
    {
        // Arrange and act: a mailbox that never touched the setting.
        $this->get('/webmail')->assertInertia(fn ($p) => $p->where('swipe', ['right' => 'delete', 'left' => 'unread']));

        // Act: save new actions.
        $this->putJson('/webmail/settings/swipe', ['right' => 'archive', 'left' => 'none'])->assertOk();

        // Assert: the page and the settings dialog both return what was saved.
        $this->get('/webmail')->assertInertia(fn ($p) => $p->where('swipe', ['right' => 'archive', 'left' => 'none']));
        $this->getJson('/webmail/settings')->assertJsonPath('swipe.right', 'archive');

        // Assert: a value outside the list is refused.
        $this->putJson('/webmail/settings/swipe', ['right' => 'explode', 'left' => 'none'])->assertStatus(422);
    }

    public function test_a_rule_is_saved_and_the_whole_script_is_sent_to_the_mail_server(): void
    {
        $this->folders();
        $sent = null;
        $this->mock(SieveClient::class, function ($m) use (&$sent) {
            $m->shouldReceive('available')->andReturn(true);
            $m->shouldReceive('replace')->once()->andReturnUsing(function ($mailbox, $script) use (&$sent) {
                $sent = [$mailbox, $script];
            });
        });

        $this->postJson('/webmail/rules', $this->rulePayload())->assertOk()->assertJsonPath('rule.name', 'Work mail');

        $this->assertDatabaseHas('mail_rules', ['mailbox_email' => 'me@a.test', 'name' => 'Work mail']);
        $this->assertSame('me@a.test', $sent[0]);
        $this->assertStringContainsString('fileinto :create "Work";', $sent[1]);
    }

    public function test_the_change_is_undone_when_the_mail_server_refuses_the_script(): void
    {
        $this->folders();
        $this->mock(SieveClient::class, function ($m) {
            $m->shouldReceive('available')->andReturn(true);
            $m->shouldReceive('replace')->andThrow(new \RuntimeException('line 3: syntax error'));
        });

        $this->postJson('/webmail/rules', $this->rulePayload())
            ->assertStatus(502)->assertJsonPath('error', 'The mail server did not accept the filters: line 3: syntax error');

        $this->assertDatabaseCount('mail_rules', 0);
    }

    public function test_a_rule_needs_a_condition_an_action_and_an_existing_folder(): void
    {
        $this->folders();
        $this->mock(SieveClient::class)->shouldReceive('available')->andReturn(true);

        $this->postJson('/webmail/rules', $this->rulePayload(['conditions' => []]))->assertStatus(422);
        $this->postJson('/webmail/rules', $this->rulePayload(['actions' => []]))->assertStatus(422);
        $this->postJson('/webmail/rules', $this->rulePayload(['conditions' => [['field' => 'from', 'op' => 'contains', 'value' => '   ']]]))->assertStatus(422);
        $this->postJson('/webmail/rules', $this->rulePayload(['actions' => [['type' => 'move', 'folder' => 'Nope']]]))
            ->assertStatus(422)->assertJsonPath('error', 'Folder "Nope" does not exist.');
        $this->postJson('/webmail/rules', $this->rulePayload(['actions' => [['type' => 'move', 'folder' => '__ALL__']]]))->assertStatus(422);
        $this->assertDatabaseCount('mail_rules', 0);
    }

    public function test_rules_can_be_changed_and_deleted_but_only_in_their_own_mailbox(): void
    {
        $this->folders();
        $this->mock(SieveClient::class, function ($m) {
            $m->shouldReceive('available')->andReturn(true);
            $m->shouldReceive('replace');
        });
        $mine = MailRule::create(['mailbox_email' => 'me@a.test', 'name' => 'Mine', 'conditions' => [['field' => 'from', 'op' => 'is', 'value' => 'a@b.c']], 'actions' => [['type' => 'read']]]);
        $other = MailRule::create(['mailbox_email' => 'other@a.test', 'name' => 'Other', 'conditions' => [['field' => 'from', 'op' => 'is', 'value' => 'a@b.c']], 'actions' => [['type' => 'read']]]);

        $this->putJson("/webmail/rules/{$mine->id}", $this->rulePayload(['name' => 'Renamed', 'enabled' => false]))->assertOk();
        $this->assertSame('Renamed', $mine->fresh()->name);
        $this->assertFalse($mine->fresh()->enabled);

        $this->putJson("/webmail/rules/{$other->id}", $this->rulePayload())->assertNotFound();
        $this->deleteJson("/webmail/rules/{$other->id}")->assertNotFound();

        $this->deleteJson("/webmail/rules/{$mine->id}")->assertOk();
        $this->assertDatabaseMissing('mail_rules', ['id' => $mine->id]);
        $this->assertDatabaseHas('mail_rules', ['id' => $other->id]);
    }
}
