<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Domain;
use App\Models\Mailbox;
use App\Models\User;
use App\Services\WebmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebmailContactsTest extends TestCase
{
    use RefreshDatabase;

    private Domain $a;

    private Domain $b;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = Domain::create(['name' => 'a.test']);
        $this->b = Domain::create(['name' => 'b.test']);
    }

    private function mailbox(Domain $domain, string $local, bool $active = true): Mailbox
    {
        return Mailbox::create([
            'domain_id' => $domain->id, 'email' => "{$local}@{$domain->name}", 'name' => ucfirst($local),
            'password' => 'x', 'quota_mb' => 100, 'is_active' => $active,
        ]);
    }

    /** The webmail is open on this mailbox, as after the "Open" button in the list. */
    private function openedOn(string $email): static
    {
        return $this->withSession(['webmail_credentials' => encrypt(['email' => $email, 'password' => 'x'])]);
    }

    public function test_an_assigned_user_gets_active_mailboxes_of_the_same_domain_without_the_open_one(): void
    {
        $me = $this->mailbox($this->a, 'me');
        $this->mailbox($this->a, 'colleague');
        $this->mailbox($this->a, 'gone', active: false);
        $this->mailbox($this->b, 'stranger');

        $user = User::factory()->create();
        $user->mailboxes()->attach($me);

        $this->actingAsFullyAuthenticated($user)->openedOn($me->email)
            ->getJson('/webmail/contacts')
            ->assertOk()
            ->assertExactJson(['contacts' => [['email' => 'colleague@a.test', 'name' => 'Colleague']]]);
    }

    public function test_an_administrator_gets_every_domain(): void
    {
        $me = $this->mailbox($this->a, 'me');
        $this->mailbox($this->b, 'other');

        $this->actingAsAdmin()->openedOn($me->email)
            ->getJson('/webmail/contacts')
            ->assertOk()
            ->assertJsonPath('contacts.0.email', 'other@b.test')
            ->assertJsonCount(1, 'contacts');
    }

    public function test_it_needs_an_open_mailbox(): void
    {
        $this->actingAsAdmin()->getJson('/webmail/contacts')->assertStatus(401);
    }

    public function test_suggestions_list_saved_external_contacts_first_and_each_address_once(): void
    {
        $me = $this->mailbox($this->a, 'me');
        $this->mailbox($this->a, 'colleague');
        Contact::create(['mailbox_email' => $me->email, 'email' => 'client@gmail.com', 'name' => 'Client']);
        // Also a mailbox of the server: shown once, with the saved name.
        Contact::create(['mailbox_email' => $me->email, 'email' => 'colleague@a.test', 'name' => 'Boss']);
        // Another mailbox's address book is not ours.
        Contact::create(['mailbox_email' => 'someone@a.test', 'email' => 'private@x.test']);

        $this->actingAsAdmin()->openedOn($me->email)
            ->getJson('/webmail/contacts')
            ->assertOk()
            ->assertExactJson(['contacts' => [
                ['email' => 'client@gmail.com', 'name' => 'Client'],
                ['email' => 'colleague@a.test', 'name' => 'Boss'],
            ]]);
    }

    public function test_a_contact_with_any_address_can_be_added_changed_and_deleted(): void
    {
        $me = $this->mailbox($this->a, 'me');
        $this->actingAsAdmin()->openedOn($me->email);

        // Act: an external address, typed in capitals with spaces around it.
        $id = $this->postJson('/webmail/address-book', ['name' => ' Ann ', 'email' => ' Ann@Outside.COM '])
            ->assertCreated()
            ->assertJsonPath('contact.email', 'ann@outside.com')
            ->assertJsonPath('contact.name', 'Ann')
            ->json('contact.id');

        $this->putJson("/webmail/address-book/{$id}", ['name' => '', 'email' => 'ann@outside.com'])
            ->assertOk()
            ->assertJsonPath('contact.name', null);

        $this->getJson('/webmail/address-book')->assertJsonCount(1, 'contacts');

        $this->deleteJson("/webmail/address-book/{$id}")->assertOk();
        $this->assertDatabaseCount('contacts', 0);
    }

    public function test_a_duplicate_or_invalid_address_is_refused_with_a_message(): void
    {
        $me = $this->mailbox($this->a, 'me');
        Contact::create(['mailbox_email' => $me->email, 'email' => 'ann@outside.com']);
        $this->actingAsAdmin()->openedOn($me->email);

        $this->postJson('/webmail/address-book', ['email' => 'ANN@outside.com'])
            ->assertStatus(422)->assertJsonPath('error', 'This address is already in your contacts.');
        $this->postJson('/webmail/address-book', ['email' => 'not-an-email'])->assertStatus(422)->assertJsonStructure(['error']);
        $this->assertDatabaseCount('contacts', 1);
    }

    public function test_one_mailbox_cannot_change_the_contacts_of_another(): void
    {
        $me = $this->mailbox($this->a, 'me');
        $other = Contact::create(['mailbox_email' => 'someone@a.test', 'email' => 'x@y.test']);
        $this->actingAsAdmin()->openedOn($me->email);

        $this->putJson("/webmail/address-book/{$other->id}", ['email' => 'hacked@y.test'])->assertNotFound();
        $this->deleteJson("/webmail/address-book/{$other->id}")->assertNotFound();
        $this->assertSame('x@y.test', $other->fresh()->email);
    }

    public function test_the_address_book_is_searched_and_paged(): void
    {
        $me = $this->mailbox($this->a, 'me');
        foreach (range(1, 12) as $i) {
            Contact::create(['mailbox_email' => $me->email, 'email' => "person{$i}@outside.com", 'name' => "Person {$i}"]);
        }
        Contact::create(['mailbox_email' => $me->email, 'email' => 'zed@acme.org', 'name' => 'Zed']);
        $this->actingAsAdmin()->openedOn($me->email);

        $this->getJson('/webmail/address-book?per_page=5&page=2')
            ->assertOk()
            ->assertJsonCount(5, 'contacts')
            ->assertJsonPath('meta.total', 13)
            ->assertJsonPath('meta.last_page', 3)
            ->assertJsonPath('meta.current_page', 2);

        // Search matches the name or the address, ignoring case.
        $this->getJson('/webmail/address-book?search=ACME')
            ->assertJsonCount(1, 'contacts')
            ->assertJsonPath('contacts.0.email', 'zed@acme.org');
    }

    public function test_forward_prefills_subject_body_and_lists_attachments_without_a_recipient(): void
    {
        $me = $this->mailbox($this->a, 'me');
        $this->mock(WebmailService::class)->shouldReceive('getThread')->once()->andReturn([[
            'uid' => 7, 'folder' => 'INBOX', 'subject' => 'Invoice', 'from' => 'Ann <ann@outside.com>', 'to' => 'me@a.test',
            'date' => '07.12.2026 10:00', 'body' => '<p>Hello</p>', 'message_id' => '<m@x>', 'seen' => true,
            'attachments' => [['id' => 'att1', 'name' => 'inv.pdf', 'size' => 10, 'content_type' => 'application/pdf']],
        ]]);

        $this->actingAsAdmin()->openedOn($me->email)
            ->getJson('/webmail/compose?forward_uid=7&quote_folder=INBOX')
            ->assertOk()
            ->assertJsonPath('to', '')
            ->assertJsonPath('subject', 'Fwd: Invoice')
            ->assertJsonPath('inReplyTo', null)
            ->assertJsonPath('forward.uid', 7)
            ->assertJsonPath('forward.attachments.0.name', 'inv.pdf')
            ->assertJsonPath('forward.attachments.0.id', 'att1');
    }

    public function test_a_message_can_be_scheduled_without_a_subject_but_not_without_a_body(): void
    {
        config(['mail_server.dovecot_master_password' => 'x']);
        $me = $this->mailbox($this->a, 'me');
        $this->actingAsAdmin()->openedOn($me->email);
        $sendAt = now()->addDay()->toIso8601String();

        $this->postJson('/webmail/schedule', ['to' => 'ann@outside.com', 'body' => '<p>Hi</p>', 'send_at' => $sendAt])->assertOk();
        $this->assertDatabaseHas('scheduled_emails', ['to' => 'ann@outside.com', 'subject' => '']);

        $this->postJson('/webmail/schedule', ['to' => 'ann@outside.com', 'subject' => 'Hello', 'send_at' => $sendAt])
            ->assertStatus(422)->assertJsonValidationErrors('body');
    }

    public function test_bulk_passes_the_action_and_the_real_messages_to_the_mail_service(): void
    {
        $me = $this->mailbox($this->a, 'me');
        $this->mock(WebmailService::class)->shouldReceive('bulk')->once()
            ->withArgs(fn ($email, $pw, $action, $items, $to) => $action === 'spam'
                && $items === [['uid' => 5, 'folder' => 'INBOX']] && $to === null)
            ->andReturn(1);

        // The scheduled item is dropped: a queued message is not in IMAP, so it cannot be reported as spam.
        $this->actingAsAdmin()->openedOn($me->email)
            ->postJson('/webmail/messages/bulk', ['action' => 'spam', 'items' => [
                ['uid' => 5, 'folder' => 'INBOX'], ['uid' => 9, 'folder' => '__SCHEDULED__'],
            ]])
            ->assertOk()->assertJsonPath('changed', 1);
    }

    public function test_bulk_refuses_an_unknown_action_a_move_without_target_and_a_virtual_target(): void
    {
        $me = $this->mailbox($this->a, 'me');
        $this->actingAsAdmin()->openedOn($me->email);
        $items = [['uid' => 1, 'folder' => 'INBOX']];

        $this->postJson('/webmail/messages/bulk', ['action' => 'explode', 'items' => $items])->assertStatus(422);
        $this->postJson('/webmail/messages/bulk', ['action' => 'move', 'items' => $items])->assertStatus(422);
        $this->postJson('/webmail/messages/bulk', ['action' => 'move', 'items' => $items, 'to' => '__ALL__'])->assertStatus(422);
    }
}
