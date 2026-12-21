<?php

namespace Database\Seeders;

use App\Models\Alias;
use App\Models\ApiKey;
use App\Models\Contact;
use App\Models\Domain;
use App\Models\Invitation;
use App\Models\Mailbox;
use App\Models\MailRule;
use App\Models\ScheduledEmail;
use App\Models\User;
use App\Models\WebmailSetting;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Demo data for local development: php artisan migrate:fresh --seed
 *
 * Every user and mailbox has the password 'correct-horse-battery'. Mailboxes are written to the
 * table Dovecot authenticates against, so on a stack connected to this database they can sign in.
 * Domains get a made-up DKIM key, nothing is written to DKIM_KEYS_PATH.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('Demo data is not seeded in production.');
        }

        // Users: one per role (see User::isAdmin, domains(), mailboxes()).
        $admin = User::factory()->admin()->create(['name' => 'Admin', 'email' => 'admin@example.com']);
        $manager = User::factory()->create(['name' => 'Domain Manager', 'email' => 'manager@example.com']);
        $member = User::factory()->create(['name' => 'Mailbox User', 'email' => 'user@example.com']);

        $cloudflare = ApiKey::factory()->create(['name' => 'Demo Cloudflare', 'created_by' => $admin->id]);

        // Domains with mailboxes and aliases.
        $acme = Domain::factory()->create(['name' => 'acme.test', 'api_key_id' => $cloudflare->id]);
        $globex = Domain::factory()->create(['name' => 'globex.test']);
        $initech = Domain::factory()->inactive()->create(['name' => 'initech.test']);

        foreach ([$acme, $globex, $initech] as $domain) {
            foreach (['info', 'sales', 'support'] as $local) {
                Mailbox::factory()->for($domain)->local($local)->create(['name' => ucfirst($local)]);
            }
            Mailbox::factory()->for($domain)->count(2)->create();
            Mailbox::factory()->for($domain)->inactive()->local('old')->create(['name' => 'Old']);
        }

        Alias::factory()->for($acme)->create(['source' => 'hello@acme.test', 'destination' => 'info@acme.test']);
        Alias::factory()->for($acme)->inactive()->create(['source' => 'jobs@acme.test', 'destination' => 'info@acme.test']);
        Alias::factory()->for($globex)->catchAll()->create(['destination' => 'support@globex.test']);

        // Access: the manager runs acme.test, the user has one mailbox of globex.test.
        $manager->domains()->attach($acme);
        $member->mailboxes()->attach(Mailbox::where('email', 'support@globex.test')->firstOrFail());

        // Webmail data of one mailbox.
        $inbox = 'info@acme.test';

        Contact::factory()->count(10)->create(['mailbox_email' => $inbox]);
        WebmailSetting::factory()->create(['mailbox_email' => $inbox, 'signature' => '<p>Acme team<br>info@acme.test</p>']);

        MailRule::factory()->create([
            'mailbox_email' => $inbox,
            'name' => 'Receipts',
            'conditions' => [['field' => 'subject', 'op' => 'contains', 'value' => 'invoice']],
            'actions' => [['type' => 'move', 'folder' => 'Receipts'], ['type' => 'read']],
            'position' => 0,
        ]);
        MailRule::factory()->disabled()->create([
            'mailbox_email' => $inbox,
            'name' => 'Boss',
            'match' => 'any',
            'conditions' => [
                ['field' => 'from', 'op' => 'is', 'value' => 'boss@globex.test'],
                ['field' => 'subject', 'op' => 'contains', 'value' => 'urgent'],
            ],
            'actions' => [['type' => 'flag']],
            'position' => 1,
        ]);

        // Pending mail is sent by the scheduler (webmail:send-scheduled) when its time comes.
        ScheduledEmail::factory()->create(['mailbox_email' => $inbox, 'to' => 'sales@globex.test', 'send_at' => now()->addDays(2)]);
        ScheduledEmail::factory()->sent()->create(['mailbox_email' => $inbox, 'to' => 'support@globex.test']);
        ScheduledEmail::factory()->failed()->create(['mailbox_email' => $inbox, 'to' => 'nobody@initech.test']);

        // Invitations: one waiting, one expired.
        Invitation::factory()->create([
            'email' => 'new@example.com',
            'invited_by' => $admin->id,
            'access' => ['domains' => [$globex->id], 'mailboxes' => []],
        ]);
        Invitation::factory()->expired()->create(['email' => 'late@example.com', 'invited_by' => $admin->id]);
    }
}
