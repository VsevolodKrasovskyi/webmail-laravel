<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** A filter of one mailbox: when the conditions match an incoming message, the actions are applied to it. */
class MailRule extends Model
{
    use HasFactory;

    public const FIELDS = ['from', 'to', 'subject'];

    public const OPERATORS = ['contains', 'is'];

    public const ACTIONS = ['move', 'read', 'flag'];

    protected $fillable = ['mailbox_email', 'name', 'enabled', 'match', 'conditions', 'actions', 'position'];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'conditions' => 'array',
            'actions' => 'array',
            'position' => 'integer',
        ];
    }
}
