<?php

namespace App\Console\Commands;

use App\Models\ApiToken;
use Illuminate\Console\Command;

/** Issue, list and revoke tokens of the REST API: `php artisan api-token create|list|revoke`. */
class ApiTokenCommand extends Command
{
    protected $signature = 'api-token {action : create, list or revoke}
        {value? : Token name for create, token id for revoke}
        {--scope=* : Zone for create: domains, mailboxes or users (repeat the option, default: all)}';

    protected $description = 'Manage tokens of the REST API (create, list, revoke)';

    public function handle(): int
    {
        return match ($this->argument('action')) {
            'create' => $this->create(),
            'list' => $this->list(),
            'revoke' => $this->revoke(),
            default => $this->failure('Action must be create, list or revoke.'),
        };
    }

    private function failure(string $message): int
    {
        $this->error($message);

        return self::FAILURE;
    }

    private function create(): int
    {
        $name = $this->argument('value');
        if (blank($name)) {
            return $this->failure('Give the token a name: php artisan api-token create "Billing app" --scope=domains');
        }

        $scopes = $this->option('scope') ?: ApiToken::SCOPES;
        $unknown = array_diff($scopes, ApiToken::SCOPES);
        if ($unknown) {
            return $this->failure('Unknown zone: '.implode(', ', $unknown).'. Available: '.implode(', ', ApiToken::SCOPES).'.');
        }

        [$token, $plain] = ApiToken::issue($name, $scopes);

        $this->info("Token #{$token->id} created for zones: ".implode(', ', $token->scopes));
        $this->line($plain);
        $this->warn('Copy it now, it is not shown again.');

        return self::SUCCESS;
    }

    private function list(): int
    {
        $this->table(
            ['ID', 'Name', 'Ends with', 'Zones', 'Last used'],
            ApiToken::orderBy('id')->get()->map(fn (ApiToken $t) => [
                $t->id, $t->name, $t->token_hint, implode(', ', $t->scopes), $t->last_used_at?->toDateTimeString() ?? 'never',
            ]),
        );

        return self::SUCCESS;
    }

    private function revoke(): int
    {
        $token = ApiToken::find($this->argument('value'));
        if (! $token) {
            return $this->failure('No token with this id. See: php artisan api-token list');
        }

        $token->delete();
        $this->info("Token #{$token->id} ({$token->name}) revoked.");

        return self::SUCCESS;
    }
}
