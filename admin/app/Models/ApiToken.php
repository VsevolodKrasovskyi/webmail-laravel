<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** A token for another application calling the REST API (`/api/v1`). Limited to zones: domains, mailboxes, users. */
class ApiToken extends Model
{
    use HasFactory;

    public const SCOPES = ['domains', 'mailboxes', 'users'];

    protected $fillable = ['name', 'token_hash', 'token_hint', 'scopes', 'created_by', 'last_used_at'];

    protected $hidden = ['token_hash'];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'last_used_at' => 'datetime',
        ];
    }

    /**
     * Creates a token. The plain text is returned once and cannot be recovered later.
     *
     * @param  array<int, string>  $scopes
     * @return array{0: self, 1: string} [token, plain text]
     */
    public static function issue(string $name, array $scopes, ?int $createdBy = null): array
    {
        $plain = 'mst_'.Str::random(40);

        $token = self::create([
            'name' => $name,
            'token_hash' => self::hash($plain),
            'token_hint' => substr($plain, -4),
            'scopes' => array_values(array_unique($scopes)),
            'created_by' => $createdBy,
        ]);

        return [$token, $plain];
    }

    public static function findByPlain(string $plain): ?self
    {
        return self::where('token_hash', self::hash($plain))->first();
    }

    public static function hash(string $plain): string
    {
        return hash('sha256', $plain);
    }

    public function allows(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    /** Written at most once a minute, so a busy integration does not update the row on every request. */
    public function markUsed(): void
    {
        if ($this->last_used_at === null || $this->last_used_at->lt(now()->subMinute())) {
            $this->forceFill(['last_used_at' => now()])->saveQuietly();
        }
    }
}
